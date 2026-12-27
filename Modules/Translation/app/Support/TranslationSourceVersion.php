<?php

namespace Modules\Translation\Support;

use App\Forkiva;

class TranslationSourceVersion
{
    /**
     * Identify the translation files so browsers replace their stored copy after an update.
     *
     * A deployment can change texts without changing the application version. Production compares
     * file sizes and times, which stays cheap enough for every application start.
     */
    public static function get(): string
    {
        $isLocal = app()->isLocal();
        $files = [];

        foreach (resolve('translation.loader')->paths() as $path) {
            foreach (supportedLocaleKeys() as $locale) {
                foreach (glob("$path/$locale/*.php") ?: [] as $file) {
                    $files[$file] = $isLocal ? sha1_file($file) : filesize($file).'-'.filemtime($file);
                }
            }
        }
        ksort($files);

        return sha1(json_encode([Forkiva::$version, $files]));
    }
}
