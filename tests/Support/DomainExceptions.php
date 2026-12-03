<?php

declare(strict_types=1);

namespace Tests\Support;

use ReflectionClass;

/**
 * Every exception class a bounded context declares, read off the filesystem.
 *
 * The catalogue is enforced, not maintained by hand: the tests that check it walk
 * `src/<Context>/Domain/Exception` and the class name follows from the path, so a rule
 * that ships with a new exception cannot quietly skip its code and its sentence.
 */
final class DomainExceptions
{
    /** @var list<string> */
    private const CONTEXTS = ['Catalog', 'Certification', 'Enrollment', 'Shared', 'Trainee'];

    /**
     * @return list<class-string>
     */
    public static function all(): array
    {
        $classes = [];

        foreach (self::CONTEXTS as $context) {
            $directory = self::sourcePath().'/'.$context.'/Domain/Exception';

            foreach (glob($directory.'/*.php') ?: [] as $file) {
                $class = sprintf('Vakproef\\%s\\Domain\\Exception\\%s', $context, basename($file, '.php'));

                if (! class_exists($class)) {
                    continue;
                }

                if ((new ReflectionClass($class))->isInterface()) {
                    continue;
                }

                $classes[] = $class;
            }
        }

        sort($classes);

        return $classes;
    }

    /**
     * An instance without running the constructor: every code is a constant, so a code
     * that needed state would fail this loudly instead of hiding.
     *
     * @param  class-string  $class
     */
    public static function instance(string $class): \Throwable
    {
        /** @var \Throwable $error */
        $error = (new ReflectionClass($class))->newInstanceWithoutConstructor();

        return $error;
    }

    /**
     * The code a class carries, read without trusting the class to declare it.
     *
     * @param  class-string  $class
     */
    public static function code(string $class): string
    {
        $error = self::instance($class);

        if (! method_exists($error, 'errorCode')) {
            throw new \RuntimeException($class.' carries no errorCode(), so no sentence can be resolved for it');
        }

        /** @var string $code */
        $code = $error->errorCode();

        return $code;
    }

    /**
     * @return array<string, string>
     */
    public static function sentences(string $locale): array
    {
        $path = dirname(__DIR__, 2).'/lang/'.$locale.'/errors.php';

        /** @var array<string, string> $sentences */
        $sentences = require $path;

        return $sentences;
    }

    private static function sourcePath(): string
    {
        return dirname(__DIR__, 2).'/src';
    }
}
