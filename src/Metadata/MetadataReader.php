<?php

declare(strict_types=1);

namespace Postino\Metadata;

use Postino\Attribute\Body;
use Postino\Attribute\Headers;
use Postino\Attribute\HttpMethod;
use Postino\Attribute\Param;
use Postino\Attribute\Path;
use Postino\Attribute\Returns;
use Postino\Exception\InvalidClientDefinition;
use Psr\Http\Message\ResponseInterface;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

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

        return new ClientMetadata(
            $class->getName(),
            $this->readHeaders($class->getAttributes(Headers::class)),
            $methods,
        );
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

        $params = [];
        $pathNames = [];
        $hasBody = false;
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
                $hasBody = true;
            }

            $params[$param->position] = $param;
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
        );
    }

    private function readParameter(string $where, ReflectionParameter $parameter): ParamMetadata
    {
        $attributes = $parameter->getAttributes(Param::class, ReflectionAttribute::IS_INSTANCEOF);
        if (count($attributes) !== 1) {
            throw new InvalidClientDefinition(sprintf(
                '%s: parameter $%s must have exactly one of #[Path], #[Query], #[Header] or #[Body], %d found.',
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

        return new ParamMetadata($attribute::class, $name, $parameter->getPosition(), $parameter->allowsNull());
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
