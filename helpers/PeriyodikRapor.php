<?php

namespace app\helpers;

use Yii;

final class PeriyodikRapor
{
    public const DIRECTORY = '@webroot/uploads/periyodik-raporlar';

    public static function fileName(string $number): ?string
    {
        $number = trim($number, ' ');
        if (!preg_match('~\A[\pL\pN][\pL\pM\pN ._()/+-]{0,99}\z~u', $number)
            || strpos($number, '..') !== false || substr($number, -1) === '.') {
            return null;
        }

        // Eski sayısal URL'leri koru; diğer numaraları kayıplı karakter dönüşümü yapmadan sakla.
        return preg_match('/\A\d{6}\.\d{4}\.\d+\z/', $number)
            ? $number . '.pdf'
            : '~' . hash('sha256', $number) . '.pdf';
    }

    public static function path(string $file): ?string
    {
        if (!preg_match('/\A(?:~[a-f0-9]{64}|[\pL\pN][\pL\pM\pN ._()+-]{0,99})\.pdf\z/u', $file)
            || strpos($file, '..') !== false
            || preg_match('/\A(?:con|prn|aux|nul|com\d|lpt\d) *\./i', $file)) {
            return null;
        }
        $dir = realpath(Yii::getAlias(self::DIRECTORY));
        if ($dir === false) {
            return null;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        return is_file($path) && !is_link($path) && dirname((string)realpath($path)) === $dir ? $path : null;
    }

    public static function exactFile(string $number): ?string
    {
        $name = self::fileName($number);
        if ($name === null) {
            return null;
        }
        if (self::path($name) !== null) {
            return $name;
        }
        $legacy = $number . '.pdf';
        return $legacy !== $name && self::path($legacy) !== null ? $legacy : null;
    }

    public static function route(string $number): ?array
    {
        $number = trim($number);
        if (self::fileName($number) === null) {
            return null;
        }
        $base = preg_replace('/ *\([^()]+\)\z/u', '', $number);
        $candidates = [$number, $base, str_replace(' ', '_', $number), str_replace(' ', '_', $base)];
        if (preg_match('/\AR\.ALT\.\d{2}\.\d{4}\z/i', $base)) {
            $candidates[] = str_replace('.', '', $base);
        }
        if (preg_match('/\A(\d+(?:\.\d+)+)\/(Rev\d+)\z/i', $base, $m)) {
            $candidates[] = $m[1] . $m[2];
            $candidates[] = $m[1];
        }
        foreach (array_unique($candidates) as $candidate) {
            $file = self::exactFile($candidate);
            if ($file !== null) {
                return ['/site/rapor', 'file' => $file];
            }
        }
        return null;
    }

    public static function isPdf(string $path): bool
    {
        if (!is_readable($path) || !preg_match('/\A%PDF-\d\.\d/', (string)file_get_contents($path, false, null, 0, 8))) {
            return false;
        }
        $tail = file_get_contents($path, false, null, max(0, filesize($path) - 4096));
        return $tail !== false && strpos($tail, '%%EOF') !== false
            && (new \finfo(FILEINFO_MIME_TYPE))->file($path) === 'application/pdf';
    }

    // Bazı firmalar .pdf uzantısıyla DER kodlu CMS SignedData gönderiyor.
    // Orijinal paketi sakla, yalnızca önizleme için imzalanan içeriği çıkar.
    public static function signedPdfContent(string $path): ?string
    {
        if (!function_exists('openssl_cms_verify') || !is_readable($path)
            || file_get_contents($path, false, null, 0, 1) !== "\x30") {
            return null;
        }
        $temp = tempnam(sys_get_temp_dir(), 'rapor-');
        if ($temp === false) {
            return null;
        }
        try {
            // İmzanın içeriğe uyumunu denetler; sertifika zincirine güven kararı vermez.
            $ok = openssl_cms_verify($path, OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY,
                null, [], null, $temp, null, null, OPENSSL_ENCODING_DER);
            if (!$ok || !self::isPdf($temp)) {
                return null;
            }
            $content = file_get_contents($temp);
            return $content === false ? null : $content;
        } finally {
            unlink($temp);
        }
    }
}
