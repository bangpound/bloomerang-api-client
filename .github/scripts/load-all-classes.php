<?php

/*
 * Loads every class under src/ through Composer's autoloader and fails if any
 * cannot be loaded. CI runs it after `composer install --no-dev`, so a class
 * that depends on a package listed only in require-dev -- which consumers
 * installing from Packagist will not have -- fails the build here instead of
 * fataling in their code.
 */

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

$failed = false;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $relative = substr($file->getPathname(), strlen($root . '/src/'), -strlen('.php'));
    $class = 'Bangpound\\Bloomerang\\Api\\' . str_replace('/', '\\', $relative);

    try {
        $loaded = class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class);
    } catch (Throwable $e) {
        $loaded = false;
        fwrite(STDERR, sprintf("%s: %s\n", $class, $e->getMessage()));
    }

    if (!$loaded) {
        fwrite(STDERR, "Cannot load $class\n");
        $failed = true;
        continue;
    }
    echo "ok $class\n";
}

exit($failed ? 1 : 0);
