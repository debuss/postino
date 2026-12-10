<?php

declare(strict_types=1);

namespace Postino\Console;

use Postino\Exception\PostinoException;
use Postino\Generator\ClassNamer;
use Postino\Generator\ClientGenerator;
use Postino\Generator\Compiler;

/**
 * The command line of Postino (vendor/bin/postino), without dependencies.
 *
 * @internal
 */
final readonly class Application
{
    public const USAGE = <<<'TXT'
        Usage:
          postino generate [--namespace=<prefix>] <directory>... <output>

        Generates the classes of the client interfaces found in the directories, one file per
        class in <output>. Add <output> to the classmap of your composer.json, then dump the
        autoloader; regenerate whenever a client interface changes:

          "autoload": { "classmap": ["<output>"] }

        Options:
          --namespace=<prefix>  namespace of the generated classes (default: Postino\Generated);
                                give the same ClassNamer to the ClientGenerator of your factory
          -h, --help            shows this help

        TXT;

    /**
     * @param list<string> $argv     the arguments, the script name first
     * @param resource     $stdout
     * @param resource     $stderr
     *
     * @return int 0 on success, 1 when the generation fails, 2 on a usage error
     */
    public function run(array $argv, $stdout, $stderr): int
    {
        $arguments = array_slice($argv, 1);

        if ($arguments === [] || array_intersect($arguments, ['-h', '--help']) !== []) {
            fwrite($arguments === [] ? $stderr : $stdout, self::USAGE);

            return $arguments === [] ? 2 : 0;
        }

        $command = array_shift($arguments);
        if ($command !== 'generate') {
            fwrite($stderr, sprintf("Unknown command \"%s\".\n\n%s", $command, self::USAGE));

            return 2;
        }

        $namespace = null;
        $paths = [];
        foreach ($arguments as $argument) {
            if (str_starts_with($argument, '--namespace=')) {
                $namespace = substr($argument, strlen('--namespace='));
            } elseif (str_starts_with($argument, '-')) {
                fwrite($stderr, sprintf("Unknown option \"%s\".\n\n%s", $argument, self::USAGE));

                return 2;
            } else {
                $paths[] = $argument;
            }
        }

        if (count($paths) < 2) {
            fwrite($stderr, "The directories of the interfaces and the output directory are needed.\n\n" . self::USAGE);

            return 2;
        }

        $output = array_pop($paths);
        $compiler = new Compiler($namespace === null ? new ClientGenerator() : new ClientGenerator(new ClassNamer($namespace)));

        try {
            $files = $compiler->compile($paths, $output);
        } catch (PostinoException $e) {
            fwrite($stderr, $e->getMessage() . "\n");

            return 1;
        }

        foreach ($files as $interface => $file) {
            fwrite($stdout, sprintf("%s => %s\n", $interface, $file));
        }
        fwrite($stdout, sprintf("%d client(s) generated in %s.\n", count($files), $output));

        return 0;
    }
}
