<?php

declare(strict_types=1);

namespace Postino\Runtime;

use BackedEnum;
use Postino\Attribute\Body;
use Postino\Attribute\Header;
use Postino\Attribute\Path;
use Postino\Attribute\Query;
use Postino\Codec\BodyEncoder;
use Postino\Exception\InvalidArgument;
use Postino\Metadata\MethodMetadata;
use Postino\Metadata\ParamMetadata;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Stringable;

/**
 * Builds the PSR-7 request of a client method call.
 *
 * @internal
 */
final readonly class RequestBuilder
{
    public function __construct(
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private BodyEncoder $encoder,
    ) {}

    /**
     * @param array<int, mixed>     $args    the call arguments, by position
     * @param array<string, string> $headers factory headers then interface #[Headers]; a later
     *                                       entry wins over an earlier one with the same name
     */
    public function build(MethodMetadata $method, array $args, string $baseUrl, array $headers = []): RequestInterface
    {
        $path = $method->path;
        $query = [];
        /** @var list<array{string, string|list<string>}> $paramHeaders */
        $paramHeaders = [];
        $hasBody = false;
        $body = null;

        foreach ($method->params as $position => $param) {
            $value = array_key_exists($position, $args) ? $args[$position] : null;

            switch ($param->kind) {
                case Path::class:
                    $path = str_replace(
                        '{' . $param->name . '}',
                        rawurlencode(self::stringify($value, $method, $param)),
                        $path,
                    );
                    break;
                case Query::class:
                    if ($value !== null) {
                        $query[$param->name] = self::queryValue($value, $method, $param);
                    }
                    break;
                case Header::class:
                    $headerValue = $value === null ? [] : self::headerValue($value, $method, $param);
                    if ($headerValue !== []) {
                        $paramHeaders[] = [$param->name, $headerValue];
                    }
                    break;
                case Body::class:
                    $hasBody = $value !== null;
                    $body = $value;
                    break;
            }
        }

        $url = rtrim($baseUrl, '/') . $path;
        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $request = $this->requestFactory->createRequest($method->verb, $url);

        // withHeader() replaces case-insensitively, so applying the layers in order
        // implements the precedence: factory < interface < method < #[Header] params.
        foreach ([...self::pairs($headers), ...self::pairs($method->headers), ...$paramHeaders] as [$name, $value]) {
            $request = $request->withHeader($name, $value);
        }

        if ($hasBody) {
            [$contentType, $encoded] = $this->encoder->encode($body);
            if (!$request->hasHeader('Content-Type')) {
                $request = $request->withHeader('Content-Type', $contentType);
            }
            $request = $request->withBody($this->streamFactory->createStream($encoded));
        }

        return $request;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return list<array{string, string}>
     */
    private static function pairs(array $headers): array
    {
        $pairs = [];
        foreach ($headers as $name => $value) {
            $pairs[] = [$name, $value];
        }

        return $pairs;
    }

    private static function stringify(mixed $value, MethodMetadata $method, ParamMetadata $param): string
    {
        return match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => (string) $value,
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof Stringable => (string) $value,
            default => throw new InvalidArgument(sprintf(
                '%s(): %s "%s" expects a scalar, a Stringable or a backed enum, %s given.',
                $method->name,
                self::label($param),
                $param->name,
                get_debug_type($value),
            )),
        };
    }

    /**
     * Normalizes a query value for http_build_query(): enums to their value, bools to
     * "true"/"false", Stringable to string; arrays recursively, null entries dropped.
     *
     * @return string|int|float|array<array-key, mixed>
     */
    private static function queryValue(mixed $value, MethodMetadata $method, ParamMetadata $param): string|int|float|array
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (!is_array($value)) {
            return self::stringify($value, $method, $param);
        }

        $normalized = [];
        foreach ($value as $key => $item) {
            if ($item !== null) {
                $normalized[$key] = self::queryValue($item, $method, $param);
            }
        }

        return $normalized;
    }

    /**
     * @return string|list<string>
     */
    private static function headerValue(mixed $value, MethodMetadata $method, ParamMetadata $param): string|array
    {
        if (!is_array($value)) {
            return self::stringify($value, $method, $param);
        }

        $values = [];
        foreach ($value as $item) {
            if ($item !== null) {
                $values[] = self::stringify($item, $method, $param);
            }
        }

        return $values;
    }

    private static function label(ParamMetadata $param): string
    {
        $separator = strrpos($param->kind, '\\');

        return '#[' . ($separator === false ? $param->kind : substr($param->kind, $separator + 1)) . ']';
    }
}
