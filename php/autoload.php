<?php
/**
 * For sites that do not use Composer: require this file once.
 */

spl_autoload_register(static function ($class) {
    $prefix = 'OnlineWebDirectory\\Site\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
