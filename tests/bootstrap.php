<?php

$bagisto = rtrim(getenv('BAGISTO_PATH') ?: '/var/www/html', '/');

$loader = require $bagisto.'/vendor/autoload.php';

$source = dirname(__DIR__).'/src';

$classMap = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') {
        $relative = substr($file->getPathname(), strlen($source) + 1, -4);

        $classMap['BagistoMercadoPagoPix\\'.str_replace('/', '\\', $relative)] = $file->getPathname();
    }
}

$loader->addClassMap($classMap);

$loader->addPsr4('BagistoMercadoPagoPix\\', $source, true);

$loader->addPsr4('BagistoMercadoPagoPix\\Tests\\', __DIR__, true);

require __DIR__.'/Helpers.php';
