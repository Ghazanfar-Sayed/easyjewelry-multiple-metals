<?php

namespace App\Support;

/**
 * ISO 3166-1 alpha-2 countries (FTA plan F3): where a customer or supplier is located. The FTA
 * Audit File lists the location of every supplier and customer and the destination country of
 * exports; a GCC customer or supplier is treated differently (intra-GCC supplies). A fixed list,
 * so it does not depend on the PHP intl extension of the server.
 */
class Countries
{
    public const UAE = 'AE';

    /** The other GCC implementing states (VAT return: intra-GCC supplies and transfers) */
    public const GCC = ['BH', 'KW', 'OM', 'QA', 'SA'];

    /** code => English name, the UAE first */
    public const LIST = [
        'AE' => 'United Arab Emirates',
        'AF' => 'Afghanistan',
        'AX' => 'Åland Islands',
        'AL' => 'Albania',
        'DZ' => 'Algeria',
        'AS' => 'American Samoa',
        'AD' => 'Andorra',
        'AO' => 'Angola',
        'AI' => 'Anguilla',
        'AQ' => 'Antarctica',
        'AG' => 'Antigua & Barbuda',
        'AR' => 'Argentina',
        'AM' => 'Armenia',
        'AW' => 'Aruba',
        'AU' => 'Australia',
        'AT' => 'Austria',
        'AZ' => 'Azerbaijan',
        'BS' => 'Bahamas',
        'BH' => 'Bahrain',
        'BD' => 'Bangladesh',
        'BB' => 'Barbados',
        'BY' => 'Belarus',
        'BE' => 'Belgium',
        'BZ' => 'Belize',
        'BJ' => 'Benin',
        'DY' => 'Benin',
        'BM' => 'Bermuda',
        'BT' => 'Bhutan',
        'BO' => 'Bolivia',
        'BA' => 'Bosnia & Herzegovina',
        'BW' => 'Botswana',
        'BV' => 'Bouvet Island',
        'BR' => 'Brazil',
        'IO' => 'British Indian Ocean Territory',
        'VG' => 'British Virgin Islands',
        'BN' => 'Brunei',
        'BG' => 'Bulgaria',
        'BF' => 'Burkina Faso',
        'HV' => 'Burkina Faso',
        'BI' => 'Burundi',
        'CI' => 'Côte d’Ivoire',
        'KH' => 'Cambodia',
        'CM' => 'Cameroon',
        'CA' => 'Canada',
        'CV' => 'Cape Verde',
        'BQ' => 'Caribbean Netherlands',
        'KY' => 'Cayman Islands',
        'CF' => 'Central African Republic',
        'TD' => 'Chad',
        'CL' => 'Chile',
        'CN' => 'China',
        'CX' => 'Christmas Island',
        'CC' => 'Cocos (Keeling) Islands',
        'CO' => 'Colombia',
        'KM' => 'Comoros',
        'CG' => 'Congo - Brazzaville',
        'CD' => 'Congo - Kinshasa',
        'ZR' => 'Congo - Kinshasa',
        'CK' => 'Cook Islands',
        'CR' => 'Costa Rica',
        'HR' => 'Croatia',
        'CU' => 'Cuba',
        'AN' => 'Curaçao',
        'CW' => 'Curaçao',
        'CY' => 'Cyprus',
        'CZ' => 'Czechia',
        'DK' => 'Denmark',
        'DJ' => 'Djibouti',
        'DM' => 'Dominica',
        'DO' => 'Dominican Republic',
        'EC' => 'Ecuador',
        'EG' => 'Egypt',
        'SV' => 'El Salvador',
        'GQ' => 'Equatorial Guinea',
        'ER' => 'Eritrea',
        'EE' => 'Estonia',
        'SZ' => 'Eswatini',
        'ET' => 'Ethiopia',
        'FK' => 'Falkland Islands',
        'FO' => 'Faroe Islands',
        'FJ' => 'Fiji',
        'FI' => 'Finland',
        'FR' => 'France',
        'FX' => 'France',
        'GF' => 'French Guiana',
        'PF' => 'French Polynesia',
        'TF' => 'French Southern Territories',
        'GA' => 'Gabon',
        'GM' => 'Gambia',
        'GE' => 'Georgia',
        'DD' => 'Germany',
        'DE' => 'Germany',
        'GH' => 'Ghana',
        'GI' => 'Gibraltar',
        'GR' => 'Greece',
        'GL' => 'Greenland',
        'GD' => 'Grenada',
        'GP' => 'Guadeloupe',
        'GU' => 'Guam',
        'GT' => 'Guatemala',
        'GG' => 'Guernsey',
        'GN' => 'Guinea',
        'GW' => 'Guinea-Bissau',
        'GY' => 'Guyana',
        'HT' => 'Haiti',
        'HM' => 'Heard & McDonald Islands',
        'HN' => 'Honduras',
        'HK' => 'Hong Kong SAR China',
        'HU' => 'Hungary',
        'IS' => 'Iceland',
        'IN' => 'India',
        'ID' => 'Indonesia',
        'IR' => 'Iran',
        'IQ' => 'Iraq',
        'IE' => 'Ireland',
        'IM' => 'Isle of Man',
        'IL' => 'Israel',
        'IT' => 'Italy',
        'JM' => 'Jamaica',
        'JP' => 'Japan',
        'JE' => 'Jersey',
        'JO' => 'Jordan',
        'KZ' => 'Kazakhstan',
        'KE' => 'Kenya',
        'KI' => 'Kiribati',
        'XK' => 'Kosovo',
        'KW' => 'Kuwait',
        'KG' => 'Kyrgyzstan',
        'LA' => 'Laos',
        'LV' => 'Latvia',
        'LB' => 'Lebanon',
        'LS' => 'Lesotho',
        'LR' => 'Liberia',
        'LY' => 'Libya',
        'LI' => 'Liechtenstein',
        'LT' => 'Lithuania',
        'LU' => 'Luxembourg',
        'MO' => 'Macao SAR China',
        'MG' => 'Madagascar',
        'MW' => 'Malawi',
        'MY' => 'Malaysia',
        'MV' => 'Maldives',
        'ML' => 'Mali',
        'MT' => 'Malta',
        'MH' => 'Marshall Islands',
        'MQ' => 'Martinique',
        'MR' => 'Mauritania',
        'MU' => 'Mauritius',
        'YT' => 'Mayotte',
        'MX' => 'Mexico',
        'FM' => 'Micronesia',
        'MD' => 'Moldova',
        'MC' => 'Monaco',
        'MN' => 'Mongolia',
        'ME' => 'Montenegro',
        'MS' => 'Montserrat',
        'MA' => 'Morocco',
        'MZ' => 'Mozambique',
        'BU' => 'Myanmar (Burma)',
        'MM' => 'Myanmar (Burma)',
        'NA' => 'Namibia',
        'NR' => 'Nauru',
        'NP' => 'Nepal',
        'NL' => 'Netherlands',
        'NC' => 'New Caledonia',
        'NZ' => 'New Zealand',
        'NI' => 'Nicaragua',
        'NE' => 'Niger',
        'NG' => 'Nigeria',
        'NU' => 'Niue',
        'NF' => 'Norfolk Island',
        'KP' => 'North Korea',
        'MK' => 'North Macedonia',
        'MP' => 'Northern Mariana Islands',
        'NO' => 'Norway',
        'OM' => 'Oman',
        'PK' => 'Pakistan',
        'PW' => 'Palau',
        'PS' => 'Palestinian Territories',
        'PA' => 'Panama',
        'PG' => 'Papua New Guinea',
        'PY' => 'Paraguay',
        'PE' => 'Peru',
        'PH' => 'Philippines',
        'PN' => 'Pitcairn Islands',
        'PL' => 'Poland',
        'PT' => 'Portugal',
        'PR' => 'Puerto Rico',
        'QA' => 'Qatar',
        'RE' => 'Réunion',
        'RO' => 'Romania',
        'RU' => 'Russia',
        'SU' => 'Russia',
        'RW' => 'Rwanda',
        'WS' => 'Samoa',
        'SM' => 'San Marino',
        'SA' => 'Saudi Arabia',
        'SN' => 'Senegal',
        'CS' => 'Serbia',
        'RS' => 'Serbia',
        'YU' => 'Serbia',
        'SC' => 'Seychelles',
        'SL' => 'Sierra Leone',
        'SG' => 'Singapore',
        'SX' => 'Sint Maarten',
        'SK' => 'Slovakia',
        'SI' => 'Slovenia',
        'SB' => 'Solomon Islands',
        'SO' => 'Somalia',
        'ZA' => 'South Africa',
        'GS' => 'South Georgia & South Sandwich Islands',
        'KR' => 'South Korea',
        'SS' => 'South Sudan',
        'ES' => 'Spain',
        'LK' => 'Sri Lanka',
        'BL' => 'St. Barthélemy',
        'SH' => 'St. Helena',
        'KN' => 'St. Kitts & Nevis',
        'LC' => 'St. Lucia',
        'MF' => 'St. Martin',
        'PM' => 'St. Pierre & Miquelon',
        'VC' => 'St. Vincent & Grenadines',
        'SD' => 'Sudan',
        'SR' => 'Suriname',
        'SJ' => 'Svalbard & Jan Mayen',
        'SE' => 'Sweden',
        'CH' => 'Switzerland',
        'SY' => 'Syria',
        'ST' => 'São Tomé & Príncipe',
        'TW' => 'Taiwan',
        'TJ' => 'Tajikistan',
        'TZ' => 'Tanzania',
        'TH' => 'Thailand',
        'TL' => 'Timor-Leste',
        'TP' => 'Timor-Leste',
        'TG' => 'Togo',
        'TK' => 'Tokelau',
        'TO' => 'Tonga',
        'TT' => 'Trinidad & Tobago',
        'TN' => 'Tunisia',
        'TR' => 'Turkey',
        'TM' => 'Turkmenistan',
        'TC' => 'Turks & Caicos Islands',
        'TV' => 'Tuvalu',
        'UM' => 'U.S. Outlying Islands',
        'VI' => 'U.S. Virgin Islands',
        'UG' => 'Uganda',
        'UA' => 'Ukraine',
        'GB' => 'United Kingdom',
        'UK' => 'United Kingdom',
        'US' => 'United States',
        'UY' => 'Uruguay',
        'UZ' => 'Uzbekistan',
        'NH' => 'Vanuatu',
        'VU' => 'Vanuatu',
        'VA' => 'Vatican City',
        'VE' => 'Venezuela',
        'VD' => 'Vietnam',
        'VN' => 'Vietnam',
        'WF' => 'Wallis & Futuna',
        'EH' => 'Western Sahara',
        'YD' => 'Yemen',
        'YE' => 'Yemen',
        'ZM' => 'Zambia',
        'RH' => 'Zimbabwe',
        'ZW' => 'Zimbabwe',
    ];

    /**
     * code => international dialling code (ITU-T E.164, digits without the "+"), for the contact
     * number of a party. Only the current ISO codes: the retired ones above (DD, SU, UK …) have none,
     * so this also lists the countries a nationality can be chosen from. Several countries share a
     * code (+1, +7, +44 …); DIAL_HOME says which one a stored number shows when it is split again.
     */
    public const DIAL_CODES = [
        'AE' => '971', 'AF' => '93', 'AX' => '358', 'AL' => '355', 'DZ' => '213', 'AS' => '1', 'AD' => '376',
        'AO' => '244', 'AI' => '1', 'AQ' => '672', 'AG' => '1', 'AR' => '54', 'AM' => '374', 'AW' => '297',
        'AU' => '61', 'AT' => '43', 'AZ' => '994', 'BS' => '1', 'BH' => '973', 'BD' => '880', 'BB' => '1',
        'BY' => '375', 'BE' => '32', 'BZ' => '501', 'BJ' => '229', 'BM' => '1', 'BT' => '975', 'BO' => '591',
        'BA' => '387', 'BW' => '267', 'BV' => '47', 'BR' => '55', 'IO' => '246', 'VG' => '1', 'BN' => '673',
        'BG' => '359', 'BF' => '226', 'BI' => '257', 'CI' => '225', 'KH' => '855', 'CM' => '237', 'CA' => '1',
        'CV' => '238', 'BQ' => '599', 'KY' => '1', 'CF' => '236', 'TD' => '235', 'CL' => '56', 'CN' => '86',
        'CX' => '61', 'CC' => '61', 'CO' => '57', 'KM' => '269', 'CG' => '242', 'CD' => '243', 'CK' => '682',
        'CR' => '506', 'HR' => '385', 'CU' => '53', 'CW' => '599', 'CY' => '357', 'CZ' => '420', 'DK' => '45',
        'DJ' => '253', 'DM' => '1', 'DO' => '1', 'EC' => '593', 'EG' => '20', 'SV' => '503', 'GQ' => '240',
        'ER' => '291', 'EE' => '372', 'SZ' => '268', 'ET' => '251', 'FK' => '500', 'FO' => '298', 'FJ' => '679',
        'FI' => '358', 'FR' => '33', 'GF' => '594', 'PF' => '689', 'TF' => '262', 'GA' => '241', 'GM' => '220',
        'GE' => '995', 'DE' => '49', 'GH' => '233', 'GI' => '350', 'GR' => '30', 'GL' => '299', 'GD' => '1',
        'GP' => '590', 'GU' => '1', 'GT' => '502', 'GG' => '44', 'GN' => '224', 'GW' => '245', 'GY' => '592',
        'HT' => '509', 'HM' => '672', 'HN' => '504', 'HK' => '852', 'HU' => '36', 'IS' => '354', 'IN' => '91',
        'ID' => '62', 'IR' => '98', 'IQ' => '964', 'IE' => '353', 'IM' => '44', 'IL' => '972', 'IT' => '39',
        'JM' => '1', 'JP' => '81', 'JE' => '44', 'JO' => '962', 'KZ' => '7', 'KE' => '254', 'KI' => '686',
        'XK' => '383', 'KW' => '965', 'KG' => '996', 'LA' => '856', 'LV' => '371', 'LB' => '961', 'LS' => '266',
        'LR' => '231', 'LY' => '218', 'LI' => '423', 'LT' => '370', 'LU' => '352', 'MO' => '853', 'MG' => '261',
        'MW' => '265', 'MY' => '60', 'MV' => '960', 'ML' => '223', 'MT' => '356', 'MH' => '692', 'MQ' => '596',
        'MR' => '222', 'MU' => '230', 'YT' => '262', 'MX' => '52', 'FM' => '691', 'MD' => '373', 'MC' => '377',
        'MN' => '976', 'ME' => '382', 'MS' => '1', 'MA' => '212', 'MZ' => '258', 'MM' => '95', 'NA' => '264',
        'NR' => '674', 'NP' => '977', 'NL' => '31', 'NC' => '687', 'NZ' => '64', 'NI' => '505', 'NE' => '227',
        'NG' => '234', 'NU' => '683', 'NF' => '672', 'KP' => '850', 'MK' => '389', 'MP' => '1', 'NO' => '47',
        'OM' => '968', 'PK' => '92', 'PW' => '680', 'PS' => '970', 'PA' => '507', 'PG' => '675', 'PY' => '595',
        'PE' => '51', 'PH' => '63', 'PN' => '64', 'PL' => '48', 'PT' => '351', 'PR' => '1', 'QA' => '974',
        'RE' => '262', 'RO' => '40', 'RU' => '7', 'RW' => '250', 'WS' => '685', 'SM' => '378', 'SA' => '966',
        'SN' => '221', 'RS' => '381', 'SC' => '248', 'SL' => '232', 'SG' => '65', 'SX' => '1', 'SK' => '421',
        'SI' => '386', 'SB' => '677', 'SO' => '252', 'ZA' => '27', 'GS' => '500', 'KR' => '82', 'SS' => '211',
        'ES' => '34', 'LK' => '94', 'BL' => '590', 'SH' => '290', 'KN' => '1', 'LC' => '1', 'MF' => '590',
        'PM' => '508', 'VC' => '1', 'SD' => '249', 'SR' => '597', 'SJ' => '47', 'SE' => '46', 'CH' => '41',
        'SY' => '963', 'ST' => '239', 'TW' => '886', 'TJ' => '992', 'TZ' => '255', 'TH' => '66', 'TL' => '670',
        'TG' => '228', 'TK' => '690', 'TO' => '676', 'TT' => '1', 'TN' => '216', 'TR' => '90', 'TM' => '993',
        'TC' => '1', 'TV' => '688', 'UM' => '1', 'VI' => '1', 'UG' => '256', 'UA' => '380', 'GB' => '44',
        'US' => '1', 'UY' => '598', 'UZ' => '998', 'VU' => '678', 'VA' => '39', 'VE' => '58', 'VN' => '84',
        'WF' => '681', 'EH' => '212', 'YE' => '967', 'ZM' => '260', 'ZW' => '263',
    ];

    /** dialling code => the country a stored number with that code is shown with, when several share it */
    public const DIAL_HOME = [
        '1' => 'US', '7' => 'RU', '39' => 'IT', '44' => 'GB', '47' => 'NO', '61' => 'AU', '64' => 'NZ', '212' => 'MA',
        '262' => 'RE', '358' => 'FI', '500' => 'FK', '590' => 'GP', '599' => 'CW', '672' => 'NF',
    ];

    public static function valid(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::LIST);
    }

    /** A posted value as a stored code (upper case), or the UAE when it is blank or unknown. */
    public static function normalize(mixed $code): string
    {
        $code = strtoupper(trim((string) $code));

        return self::valid($code) ? $code : self::UAE;
    }

    public static function name(?string $code): string
    {
        return self::LIST[$code ?? ''] ?? '';
    }

    public static function isUae(?string $code): bool
    {
        return ($code ?: self::UAE) === self::UAE;
    }

    public static function isGcc(?string $code): bool
    {
        return in_array($code, self::GCC, true);
    }

    /** The dialling code of a country (digits, no "+"), '' when it has none. */
    public static function dialCode(?string $code): string
    {
        return self::DIAL_CODES[strtoupper((string) $code)] ?? '';
    }

    /** The country a number with this dialling code is shown with ('' when the code is unknown). */
    public static function dialHome(string $dial): string
    {
        return self::DIAL_HOME[$dial] ?? (string) (array_search($dial, self::DIAL_CODES, true) ?: '');
    }

    /** The flag emoji of a country (two regional indicator letters). */
    public static function flag(?string $code): string
    {
        $code = strtoupper((string) $code);
        if (! preg_match('/^[A-Z]{2}$/', $code)) {
            return '';
        }

        return mb_chr(0x1F1E6 + ord($code[0]) - 65).mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }

    /** The contact number's dialling-code picker: code => "🇦🇪 +971 United Arab Emirates", the UAE first. */
    public static function dialOptions(): array
    {
        $options = [];
        foreach (self::DIAL_CODES as $code => $dial) {
            $options[$code] = self::flag($code).' +'.$dial.' '.self::LIST[$code];
        }

        return $options;
    }

    /**
     * The nationality picker: name => name of every current country (tbl_party.nationality holds the
     * country name, which the KYC print, the By Nationality reports and the AI tools show as stored).
     * A stored value that is not one of them (typed freely before the list) is kept as an option.
     */
    public static function nationalityOptions(?string $current = null): array
    {
        $names = array_map(fn (string $code) => self::LIST[$code], array_keys(self::DIAL_CODES));
        $options = array_combine($names, $names);

        $current = trim((string) $current);
        if ($current !== '' && ! isset($options[$current])) {
            $options = [$current => $current] + $options;
        }

        return $options;
    }

    /**
     * A posted nationality as the stored value: a country name of the list (or its ISO code), '' for
     * none, or the party's $current value unchanged. Anything else is an error (null).
     */
    public static function nationalityFromInput(mixed $value, ?string $current = null): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || $value === trim((string) $current)) {
            return $value;
        }

        $options = self::nationalityOptions();
        if (isset($options[$value])) {
            return $value;
        }

        $code = strtoupper($value);

        return isset(self::DIAL_CODES[$code]) ? self::LIST[$code] : null;
    }
}
