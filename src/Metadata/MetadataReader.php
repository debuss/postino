<?php

declare(strict_types=1);

namespace Postino\Metadata;

use Postino\Attribute\Body;
use Postino\Attribute\Field;
use Postino\Attribute\FormUrlEncoded;
use Postino\Attribute\HeaderMap;
use Postino\Attribute\Headers;
use Postino\Attribute\HttpClient;
use Postino\Attribute\HttpMethod;
use Postino\Attribute\Multipart;
use Postino\Attribute\Param;
use Postino\Attribute\Part;
use Postino\Attribute\Path;
use Postino\Attribute\QueryMap;
use Postino\Attribute\Returns;
use Postino\Codec\ErrorDecoder;
use Postino\Exception\InvalidClientDefinition;
use Psr\Http\Message\ResponseInterface;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

/**
 * Reads a client interface through Reflection and validates it.
 *
 * Every problem is reported as an InvalidClientDefinition naming "Interface::method()"
 * and, when relevant, the parameter.
 */
final class MetadataReader
{
    private const PLACEHOLDER = '/\{([A-Za-z_][A-Za-z0-9_]*)\}/';

    /**
     * @param class-string $interface
     *
     * @throws InvalidClientDefinition
     */
    public function read(string $interface): ClientMetadata
    {
        if (!interface_exists($interface)) {
            throw new InvalidClientDefinition(sprintf(
                class_exists($interface) || enum_exists($interface) || trait_exists($interface)
                    ? '%s is not an interface.'
                    : '%s does not exist.',
                $interface,
            ));
        }

        $class = new ReflectionClass($interface);

        $methods = [];
        foreach ($class->getMethods() as $method) {
            $methods[$method->getName()] = $this->readMethod($class->getName(), $method);
        }

        [$baseUrl, $errorDecoder] = $this->readHttpClient($class);

        return new ClientMetadata(
            $class->getName(),
            $this->readHeaders($class->getAttributes(Headers::class)),
            $methods,
            $baseUrl,
            $errorDecoder,
        );
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return array{string|null, class-string<ErrorDecoder>|null}
     */
    private function readHttpClient(ReflectionClass $class): array
    {
        $attributes = $class->getAttributes(HttpClient::class);
        if ($attributes === []) {
            return [null, null];
        }

        $httpClient = $attributes[0]->newInstance();
        $baseUrl = $httpClient->baseUrl;
        if ($baseUrl !== null && trim($baseUrl) === '') {
            throw new InvalidClientDefinition(sprintf('%s: #[HttpClient] has an empty base URL.', $class->getName()));
        }

        $errorDecoder = $httpClient->errorDecoder;
        if ($errorDecoder !== null && !is_subclass_of($errorDecoder, ErrorDecoder::class)) {
            throw new InvalidClientDefinition(sprintf(
                '%s: the error decoder %s of #[HttpClient] is not a class implementing %s.',
                $class->getName(),
                $errorDecoder,
                ErrorDecoder::class,
            ));
        }

        return [$baseUrl, $errorDecoder];
    }

    /**
     * @param class-string $interface
     */
    private function readMethod(string $interface, ReflectionMethod $method): MethodMetadata
    {
        $where = sprintf('%s::%s()', $interface, $method->getName());

        if ($method->isStatic()) {
            throw new InvalidClientDefinition(sprintf('%s: static methods are not allowed on a client interface.', $where));
        }

        $httpAttributes = $method->getAttributes(HttpMethod::class, ReflectionAttribute::IS_INSTANCEOF);
        if (count($httpAttributes) !== 1) {
            throw new InvalidClientDefinition(sprintf(
                '%s must have exactly one HTTP method attribute (#[Get], #[Post]...), %d found.',
                $where,
                count($httpAttributes),
            ));
        }
        $http = $httpAttributes[0]->newInstance();
        $verb = $http->verb();

        if (!str_starts_with($http->path, '/')) {
            throw new InvalidClientDefinition(sprintf('%s: the path "%s" must start with "/".', $where, $http->path));
        }

        $formUrlEncoded = $method->getAttributes(FormUrlEncoded::class) !== [];
        $multipart = $method->getAttributes(Multipart::class) !== [];
        if ($formUrlEncoded && $multipart) {
            throw new InvalidClientDefinition(sprintf('%s cannot be both #[FormUrlEncoded] and #[Multipart].', $where));
        }
        if (($formUrlEncoded || $multipart) && ($verb === 'GET' || $verb === 'HEAD')) {
            throw new InvalidClientDefinition(sprintf(
                '%s: #[%s] is not allowed on a %s request.',
                $where,
                $formUrlEncoded ? 'FormUrlEncoded' : 'Multipart',
                $verb,
            ));
        }

        $params = [];
        $pathNames = [];
        $hasBody = false;
        $hasFields = false;
        $hasParts = false;
        foreach ($method->getParameters() as $parameter) {
            $param = $this->readParameter($where, $parameter);

            if ($param->kind === Path::class) {
                if (in_array($param->name, $pathNames, true)) {
                    throw new InvalidClientDefinition(sprintf(
                        '%s: parameter $%s binds the placeholder {%s}, which is already bound by another #[Path].',
                        $where,
                        $parameter->getName(),
                        $param->name,
                    ));
                }
                $pathNames[] = $param->name;
            }

            if ($param->kind === Body::class) {
                if ($hasBody) {
                    throw new InvalidClientDefinition(sprintf(
                        '%s: parameter $%s is a second #[Body]; only one is allowed.',
                        $where,
                        $parameter->getName(),
                    ));
                }
                if ($verb === 'GET' || $verb === 'HEAD') {
                    throw new InvalidClientDefinition(sprintf(
                        '%s: parameter $%s: #[Body] is not allowed on a %s request.',
                        $where,
                        $parameter->getName(),
                        $verb,
                    ));
                }
                if ($formUrlEncoded || $multipart) {
                    throw new InvalidClientDefinition(sprintf(
                        '%s: parameter $%s: #[Body] is not allowed on a #[%s] method.',
                        $where,
                        $parameter->getName(),
                        $formUrlEncoded ? 'FormUrlEncoded' : 'Multipart',
                    ));
                }
                $hasBody = true;
            }

            if ($param->kind === Field::class && !$formUrlEncoded) {
                throw new InvalidClientDefinition(sprintf(
                    '%s: parameter $%s is a #[Field], the method needs #[FormUrlEncoded].',
                    $where,
                    $parameter->getName(),
                ));
            }
            if ($param->kind === Part::class && !$multipart) {
                throw new InvalidClientDefinition(sprintf(
                    '%s: parameter $%s is a #[Part], the method needs #[Multipart].',
                    $where,
                    $parameter->getName(),
                ));
            }
            $hasFields = $hasFields || $param->kind === Field::class;
            $hasParts = $hasParts || $param->kind === Part::class;

            $params[$param->position] = $param;
        }

        if ($formUrlEncoded && !$hasFields) {
            throw new InvalidClientDefinition(sprintf('%s is #[FormUrlEncoded] but has no #[Field] parameter.', $where));
        }
        if ($multipart && !$hasParts) {
            throw new InvalidClientDefinition(sprintf('%s is #[Multipart] but has no #[Part] parameter.', $where));
        }

        preg_match_all(self::PLACEHOLDER, $http->path, $matches);
        $placeholders = array_values(array_unique($matches[1]));

        foreach ($placeholders as $placeholder) {
            if (!in_array($placeholder, $pathNames, true)) {
                throw new InvalidClientDefinition(sprintf(
                    '%s: the placeholder {%s} in "%s" has no matching #[Path] parameter.',
                    $where,
                    $placeholder,
                    $http->path,
                ));
            }
        }
        foreach ($params as $param) {
            if ($param->kind === Path::class && !in_array($param->name, $placeholders, true)) {
                throw new InvalidClientDefinition(sprintf(
                    '%s: parameter $%s is a #[Path] but "%s" has no {%s} placeholder.',
                    $where,
                    $method->getParameters()[$param->position]->getName(),
                    $http->path,
                    $param->name,
                ));
            }
        }

        [$returnType, $nullable] = $this->readReturnType($where, $method);

        return new MethodMetadata(
            $method->getName(),
            $verb,
            $http->path,
            $params,
            $this->readHeaders($method->getAttributes(Headers::class)),
            $returnType,
            $nullable,
            $formUrlEncoded,
            $multipart,
        );
    }

    private function readParameter(string $where, ReflectionParameter $parameter): ParamMetadata
    {
        $attributes = $parameter->getAttributes(Param::class, ReflectionAttribute::IS_INSTANCEOF);
        if (count($attributes) !== 1) {
            throw new InvalidClientDefinition(sprintf(
                '%s: parameter $%s must have exactly one Postino parameter attribute (#[Path], #[Query], #[Header], #[Body]...), %d found.',
                $where,
                $parameter->getName(),
                count($attributes),
            ));
        }

        $attribute = $attributes[0]->newInstance();
        $name = $attribute->name ?? $parameter->getName();

        if ($name === '') {
            throw new InvalidClientDefinition(sprintf('%s: parameter $%s has an empty name.', $where, $parameter->getName()));
        }

        // A null path segment makes no sense. Untyped and mixed parameters are checked at call time.
        $type = $parameter->getType();
        $explicitlyNullable = $type !== null && $type->allowsNull()
            && !($type instanceof ReflectionNamedType && $type->getName() === 'mixed');
        if ($attribute instanceof Path && $explicitlyNullable) {
            throw new InvalidClientDefinition(sprintf(
                '%s: parameter $%s is a #[Path] and cannot be nullable.',
                $where,
                $parameter->getName(),
            ));
        }

        if (($attribute instanceof QueryMap || $attribute instanceof HeaderMap) && !self::acceptsArray($type)) {
            throw new InvalidClientDefinition(sprintf(
                '%s: parameter $%s is a #[%s] and must accept an array.',
                $where,
                $parameter->getName(),
                $attribute instanceof QueryMap ? 'QueryMap' : 'HeaderMap',
            ));
        }

        return new ParamMetadata(
            $attribute::class,
            $name,
            $parameter->getPosition(),
            $parameter->allowsNull(),
            $attribute instanceof Part ? $attribute->filename : null,
            $attribute instanceof Part ? $attribute->contentType : null,
        );
    }

    /**
     * Whether an array can be given: no type, mixed, array or iterable (nullable or in a union).
     */
    private static function acceptsArray(?ReflectionType $type): bool
    {
        if ($type === null) {
            return true;
        }

        $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
        foreach ($types as $single) {
            if ($single instanceof ReflectionNamedType && in_array($single->getName(), ['array', 'iterable', 'mixed'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{string, bool}
     */
    private function readReturnType(string $where, ReflectionMethod $method): array
    {
        $type = $method->getReturnType();

        if ($type === null) {
            return ['mixed', true];
        }

        if (!$type instanceof ReflectionNamedType) {
            throw new InvalidClientDefinition(sprintf(
                '%s: the return type %s is not supported; union and intersection types are not allowed (except T|null).',
                $where,
                (string) $type,
            ));
        }

        $name = $type->getName();
        $nullable = $type->allowsNull();

        if ($name === 'void' || $name === 'never') {
            return [$name, false];
        }

        if (strcasecmp(ltrim($name, '\\'), ResponseInterface::class) === 0) {
            return [ResponseInterface::class, $nullable];
        }

        $returns = $method->getAttributes(Returns::class);
        if ($returns !== []) {
            $declared = trim($returns[0]->newInstance()->type);
            if ($declared === '') {
                throw new InvalidClientDefinition(sprintf('%s: #[Returns] needs a non-empty type.', $where));
            }

            return [$declared, $nullable];
        }

        if ($nullable && $name !== 'mixed' && $name !== 'null') {
            return ['?' . $name, true];
        }

        return [$name, $nullable];
    }

    /**
     * @param array<ReflectionAttribute<Headers>> $attributes
     *
     * @return array<string, string>
     */
    private function readHeaders(array $attributes): array
    {
        foreach ($attributes as $attribute) {
            return $attribute->newInstance()->headers;
        }

        return [];
    }
}
