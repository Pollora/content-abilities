<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';

// The media abilities load wp-admin files from it.
defined('ABSPATH') || define('ABSPATH', __DIR__.'/Fixtures/wordpress/');

defined('MINUTE_IN_SECONDS') || define('MINUTE_IN_SECONDS', 60);
defined('OBJECT') || define('OBJECT', 'OBJECT');
defined('ARRAY_A') || define('ARRAY_A', 'ARRAY_A');

// Minimal doubles for the core classes the package type-hints against.
require_once __DIR__.'/Fixtures/wp-classes.php';
require_once __DIR__.'/Fixtures/wpdb.php';
