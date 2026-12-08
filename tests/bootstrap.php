<?php

$bagisto = rtrim(getenv('BAGISTO_PATH') ?: '/var/www/html', '/');

$loader = require $bagisto.'/vendor/autoload.php';

$loader->addPsr4('BagistoMercadoPagoPix\\', dirname(__DIR__).'/src');

$loader->addPsr4('BagistoMercadoPagoPix\\Tests\\', __DIR__);

require __DIR__.'/Helpers.php';
