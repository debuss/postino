<?php

declare(strict_types=1);

namespace Postino\Runtime;

use BackedEnum;
use Postino\Attribute\Body;
use Postino\Attribute\Field;
use Postino\Attribute\Header;
use Postino\Attribute\HeaderMap;
use Postino\Attribute\Part;
use Postino\Attribute\Path;
use Postino\Attribute\Query;
use Postino\Attribute\QueryMap;
use Postino\Codec\BodyEncoder;
use Postino\Exception\InvalidArgument;
use Postino\Metadata\MethodMetadata;
use Postino\Metadata\ParamMetadata;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use SplFileInfo;
use Stringable;
use Traversable;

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
     * @param array<int, mixed>     $args    the call arguments, by position (a variadic one is an array)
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
        /** @var array<array-key, mixed> $fields */
        $fields = [];
        /** @var list<array{ParamMetadata, mixed}> $parts */
        $parts = [];

        foreach ($method->params as $position => $param) {
            $value = array_key_exists($position, $args) ? $args[$position] : null;

            switch ($param->kind) {
                case QueryMap::class:
                    foreach (self::map($value, $method, $param) as $key => $item) {
                        $query[$key] = self::queryValue($item, $method, $param);
                    }
                    break;
                case HeaderMap::class:
                    foreach (self::map($value, $method, $param) as $key => $item) {
                        $headerValue = self::headerValue($item, $method, $param);
                        if ($headerValue !== []) {
                            $paramHeaders[] = [$key, $headerValue];
                        }
                    }
                    break;
                case Field::class:
                    if ($value !== null) {
                        $fields[$param->name] = self::queryValue($value, $method, $param);
                    }
                    break;
                case Part::class:
                    foreach (is_array($value) && array_is_list($value) ? $value : [$value] as $item) {
                        if ($item !== null) {
                            $parts[] = [$param, $item];
                        }
                    }
                    break;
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

        if ($method->formUrlEncoded) {
            if (!$request->hasHeader('Content-Type')) {
                $request = $request->withHeader('Content-Type', 'application/x-www-form-urlencoded');
            }
            $request = $request->withBody($this->streamFactory->createStream(
                http_build_query($fields, '', '&', PHP_QUERY_RFC1738),
            ));
        } elseif ($method->multipart) {
            $boundary = 'postino-' . bin2hex(random_bytes(16));
            $request = $request
                ->withHeader('Content-Type', 'multipart/form-data; boundary=' . $boundary)
                ->withBody($this->streamFactory->createStream(self::multipart($parts, $boundary, $method)));
        } elseif ($hasBody) {
            [$contentType, $encoded] = $this->encoder->encode($body);
            if (!$request->hasHeader('Content-Type')) {
                $request = $request->withHeader('Content-Type', $contentType);
            }
            $request = $request->withBody($this->streamFactory->createStream($encoded));
        }

        return $request;
    }

    /**
     * The entries of a #[QueryMap] or #[HeaderMap] value, without the null ones.
     *
     * @return array<string, mixed>
     */
    private static function map(mixed $value, MethodMetadata $method, ParamMetadata $param): array
    {
        if ($value === null) {
            return [];
        }

        if ($value instanceof Traversable) {
            $value = iterator_to_array($value);
        }

        if (!is_array($value)) {
            throw new InvalidArgument(sprintf(
                '%s(): %s "%s" expects an array, %s given.',
                $method->name,
                self::label($param),
                $param->name,
                get_debug_type($value),
            ));
        }

        $entries = [];
        foreach ($value as $key => $item) {
            if (!is_string($key) || $key === '') {
                throw new InvalidArgument(sprintf(
                    '%s(): %s "%s" expects non-empty string keys, %s given.',
                    $method->name,
                    self::label($param),
                    $param->name,
                    var_export($key, true),
                ));
            }
            if ($item !== null) {
                $entries[$key] = $item;
            }
        }

        return $entries;
    }

    /**
     * @param list<array{ParamMetadata, mixed}> $parts
     */
    private static function multipart(array $parts, string $boundary, MethodMetadata $method): string
    {
        $body = '';
        foreach ($parts as [$param, $value]) {
            if ($value instanceof StreamInterface) {
                $uri = $value->getMetadata('uri');
                $filename = $param->filename ?? (is_string($uri) && !str_contains($uri, '://') ? basename($uri) : $param->name);
                if ($value->isSeekable()) {
                    $value->rewind();
                }
                $content = $value->getContents();
                $contentType = $param->contentType ?? 'application/octet-stream';
            } elseif ($value instanceof SplFileInfo) {
                $filename = $param->filename ?? $value->getBasename();
                $content = $value->isFile() && $value->isReadable() ? file_get_contents($value->getPathname()) : false;
                if ($content === false) {
                    throw new InvalidArgument(sprintf(
                        '%s(): #[Part] "%s" cannot read the file "%s".',
                        $method->name,
                        $param->name,
                        $value->getPathname(),
                    ));
                }
                $contentType = $param->contentType ?? 'application/octet-stream';
            } else {
                $filename = $param->filename;
                $content = self::stringify($value, $method, $param);
                $contentType = $param->contentType ?? ($filename === null ? null : 'application/octet-stream');
            }

            $body .= '--' . $boundary . "\r\n"
                . 'Content-Disposition: form-data; name="' . self::quote($param->name) . '"'
                . ($filename === null ? '' : '; filename="' . self::quote($filename) . '"') . "\r\n"
                . ($contentType === null ? '' : 'Content-Type: ' . $contentType . "\r\n")
                . "\r\n" . $content . "\r\n";
        }

        return $body . '--' . $boundary . "--\r\n";
    }

    /**
     * Escapes a name or a filename of a Content-Disposition header, as browsers do (WHATWG).
     */
    private static function quote(string $value): string
    {
        return str_replace(["\r", "\n", '"'], ['%0D', '%0A', '%22'], $value);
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
     * "true"/"false", Stringable to string; arrays recursively, null entries dropped (a list is reindexed).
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

        // A list stays a list without its null items: a[0]=x&a[1]=y, not a[0]=x&a[2]=y.
        return array_is_list($value) ? array_values($normalized) : $normalized;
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
