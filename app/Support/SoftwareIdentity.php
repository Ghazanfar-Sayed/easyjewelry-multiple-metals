<?php

namespace App\Support;

/**
 * Who made this software and which version is running (FTA plan F1, config/fta.php).
 *
 * Used by the FTA Audit File ("ProductVersion", "FAFVersion") and the VAT return file credentials,
 * and shown in both user menus. The version comes from the VERSION file at the project root.
 */
class SoftwareIdentity
{
    public static function name(): string
    {
        return (string) config('fta.software_name', 'Easy Jewelry');
    }

    public static function version(): string
    {
        static $version = null;

        if ($version === null) {
            $file = base_path('VERSION');
            $version = is_file($file) ? trim((string) file_get_contents($file)) : '';
            $version = $version !== '' ? $version : '0.0.0';
        }

        return $version;
    }

    /** "Easy Jewelry 1.0.0" — the FAF ProductVersion field (String[100]). */
    public static function productVersion(): string
    {
        return self::name().' '.self::version();
    }

    public static function vendorName(): string
    {
        return trim((string) config('fta.vendor_name', ''));
    }

    /** The vendor number assigned by the FTA at certification ('' until then). */
    public static function vendorRegistrationNumber(): string
    {
        return trim((string) config('fta.vendor_registration_number', ''));
    }

    public static function fafVersion(): string
    {
        return (string) config('fta.faf_version', 'FAFv1.0.0');
    }
}
