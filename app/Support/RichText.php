<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Sanea el HTML del editor de descripciones antes de guardarlo: solo formato básico
 * (párrafos, negrita, listas, enlaces http/https), sin scripts, estilos ni atributos de eventos.
 */
class RichText
{
    public static function sanitize(?string $html): ?string
    {
        if (blank(strip_tags((string) $html))) {
            return null;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', storage_path('framework/cache'));
        $config->set('HTML.Allowed', 'p,br,strong,b,em,i,u,s,ul,ol,li,h2,h3,h4,blockquote,a[href]');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('HTML.TargetBlank', true);

        return trim((new HTMLPurifier($config))->purify($html));
    }
}
