<?php

namespace App\Enums;

/**
 * The ISO 4217 currencies a property can use for its prices.
 *
 * Generated from ISO 4217 List One, published 2026-09-17
 * (https://www.six-group.com/en/products-services/financial-information/data-standards.html).
 * Fund codes and codes without a minor unit (precious metals, bond units, SDR,
 * XTS and XXX) are left out, because prices are stored in integer minor units.
 */
enum Currency: string
{
    case Aed = 'AED';
    case Afn = 'AFN';
    case All = 'ALL';
    case Amd = 'AMD';
    case Aoa = 'AOA';
    case Ars = 'ARS';
    case Aud = 'AUD';
    case Awg = 'AWG';
    case Azn = 'AZN';
    case Bam = 'BAM';
    case Bbd = 'BBD';
    case Bdt = 'BDT';
    case Bhd = 'BHD';
    case Bif = 'BIF';
    case Bmd = 'BMD';
    case Bnd = 'BND';
    case Bob = 'BOB';
    case Brl = 'BRL';
    case Bsd = 'BSD';
    case Btn = 'BTN';
    case Bwp = 'BWP';
    case Byn = 'BYN';
    case Bzd = 'BZD';
    case Cad = 'CAD';
    case Cdf = 'CDF';
    case Chf = 'CHF';
    case Clp = 'CLP';
    case Cny = 'CNY';
    case Cop = 'COP';
    case Crc = 'CRC';
    case Cup = 'CUP';
    case Cve = 'CVE';
    case Czk = 'CZK';
    case Djf = 'DJF';
    case Dkk = 'DKK';
    case Dop = 'DOP';
    case Dzd = 'DZD';
    case Egp = 'EGP';
    case Ern = 'ERN';
    case Etb = 'ETB';
    case Eur = 'EUR';
    case Fjd = 'FJD';
    case Fkp = 'FKP';
    case Gbp = 'GBP';
    case Gel = 'GEL';
    case Ghs = 'GHS';
    case Gip = 'GIP';
    case Gmd = 'GMD';
    case Gnf = 'GNF';
    case Gtq = 'GTQ';
    case Gyd = 'GYD';
    case Hkd = 'HKD';
    case Hnl = 'HNL';
    case Htg = 'HTG';
    case Huf = 'HUF';
    case Idr = 'IDR';
    case Ils = 'ILS';
    case Inr = 'INR';
    case Iqd = 'IQD';
    case Irr = 'IRR';
    case Isk = 'ISK';
    case Jmd = 'JMD';
    case Jod = 'JOD';
    case Jpy = 'JPY';
    case Kes = 'KES';
    case Kgs = 'KGS';
    case Khr = 'KHR';
    case Kmf = 'KMF';
    case Kpw = 'KPW';
    case Krw = 'KRW';
    case Kwd = 'KWD';
    case Kyd = 'KYD';
    case Kzt = 'KZT';
    case Lak = 'LAK';
    case Lbp = 'LBP';
    case Lkr = 'LKR';
    case Lrd = 'LRD';
    case Lsl = 'LSL';
    case Lyd = 'LYD';
    case Mad = 'MAD';
    case Mdl = 'MDL';
    case Mga = 'MGA';
    case Mkd = 'MKD';
    case Mmk = 'MMK';
    case Mnt = 'MNT';
    case Mop = 'MOP';
    case Mru = 'MRU';
    case Mur = 'MUR';
    case Mvr = 'MVR';
    case Mwk = 'MWK';
    case Mxn = 'MXN';
    case Myr = 'MYR';
    case Mzn = 'MZN';
    case Nad = 'NAD';
    case Ngn = 'NGN';
    case Nio = 'NIO';
    case Nok = 'NOK';
    case Npr = 'NPR';
    case Nzd = 'NZD';
    case Omr = 'OMR';
    case Pab = 'PAB';
    case Pen = 'PEN';
    case Pgk = 'PGK';
    case Php = 'PHP';
    case Pkr = 'PKR';
    case Pln = 'PLN';
    case Pyg = 'PYG';
    case Qar = 'QAR';
    case Ron = 'RON';
    case Rsd = 'RSD';
    case Rub = 'RUB';
    case Rwf = 'RWF';
    case Sar = 'SAR';
    case Sbd = 'SBD';
    case Scr = 'SCR';
    case Sdg = 'SDG';
    case Sek = 'SEK';
    case Sgd = 'SGD';
    case Shp = 'SHP';
    case Sle = 'SLE';
    case Sos = 'SOS';
    case Srd = 'SRD';
    case Ssp = 'SSP';
    case Stn = 'STN';
    case Svc = 'SVC';
    case Syp = 'SYP';
    case Szl = 'SZL';
    case Thb = 'THB';
    case Tjs = 'TJS';
    case Tmt = 'TMT';
    case Tnd = 'TND';
    case Top = 'TOP';
    case Try = 'TRY';
    case Ttd = 'TTD';
    case Twd = 'TWD';
    case Tzs = 'TZS';
    case Uah = 'UAH';
    case Ugx = 'UGX';
    case Usd = 'USD';
    case Uyu = 'UYU';
    case Uzs = 'UZS';
    case Ved = 'VED';
    case Ves = 'VES';
    case Vnd = 'VND';
    case Vuv = 'VUV';
    case Wst = 'WST';
    case Xaf = 'XAF';
    case Xcd = 'XCD';
    case Xcg = 'XCG';
    case Xof = 'XOF';
    case Xpf = 'XPF';
    case Yer = 'YER';
    case Zar = 'ZAR';
    case Zmw = 'ZMW';
    case Zwg = 'ZWG';

    /** Get the number of decimal places defined by ISO 4217. */
    public function minorUnitDigits(): int
    {
        return match ($this) {
            self::Bif, self::Clp, self::Djf, self::Gnf, self::Isk, self::Jpy,
            self::Kmf, self::Krw, self::Pyg, self::Rwf, self::Ugx, self::Vnd,
            self::Vuv, self::Xaf, self::Xof, self::Xpf => 0,
            self::Bhd, self::Iqd, self::Jod, self::Kwd, self::Lyd,
            self::Omr, self::Tnd => 3,
            default => 2,
        };
    }

    /**
     * Get a validation pattern for a non-negative decimal amount with up to
     * 12 whole digits and this currency's decimal precision.
     */
    public function amountPattern(): string
    {
        $digits = $this->minorUnitDigits();
        $fraction = $digits ? "(?:\\.[0-9]{1,$digits})?" : '';

        return "/\\A[0-9]{1,12}$fraction\\z/";
    }

    /** Get the largest amount amountPattern() accepts, in minor units. */
    public function maxMinorUnits(): int
    {
        return 10 ** (12 + $this->minorUnitDigits()) - 1;
    }

    /** Convert an amount that matches amountPattern() to integer minor units. */
    public function toMinorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) ($whole.str_pad($fraction, $this->minorUnitDigits(), '0'));
    }

    /** Format integer minor units as a plain decimal string, such as 1200.50. */
    public function formatMinorUnits(int $minor): string
    {
        $digits = $this->minorUnitDigits();

        if ($digits === 0) {
            return (string) $minor;
        }

        $amount = str_pad((string) $minor, $digits + 1, '0', STR_PAD_LEFT);

        return substr($amount, 0, -$digits).'.'.substr($amount, -$digits);
    }

    /**
     * Get the currency choices for a price form, with each currency's decimal precision.
     *
     * @return list<array{value: string, label: string, digits: int}>
     */
    public static function options(): array
    {
        return array_values(array_map(fn (self $currency): array => [
            'value' => $currency->value,
            'label' => $currency->label(),
            'digits' => $currency->minorUnitDigits(),
        ], self::cases()));
    }

    /**
     * Get the ISO 4217 name of the currency.
     */
    public function label(): string
    {
        return match ($this) {
            self::Aed => 'UAE Dirham',
            self::Afn => 'Afghani',
            self::All => 'Lek',
            self::Amd => 'Armenian Dram',
            self::Aoa => 'Kwanza',
            self::Ars => 'Argentine Peso',
            self::Aud => 'Australian Dollar',
            self::Awg => 'Aruban Florin',
            self::Azn => 'Azerbaijan Manat',
            self::Bam => 'Convertible Mark',
            self::Bbd => 'Barbados Dollar',
            self::Bdt => 'Taka',
            self::Bhd => 'Bahraini Dinar',
            self::Bif => 'Burundi Franc',
            self::Bmd => 'Bermudian Dollar',
            self::Bnd => 'Brunei Dollar',
            self::Bob => 'Boliviano',
            self::Brl => 'Brazilian Real',
            self::Bsd => 'Bahamian Dollar',
            self::Btn => 'Ngultrum',
            self::Bwp => 'Pula',
            self::Byn => 'Belarusian Ruble',
            self::Bzd => 'Belize Dollar',
            self::Cad => 'Canadian Dollar',
            self::Cdf => 'Congolese Franc',
            self::Chf => 'Swiss Franc',
            self::Clp => 'Chilean Peso',
            self::Cny => 'Yuan Renminbi',
            self::Cop => 'Colombian Peso',
            self::Crc => 'Costa Rican Colon',
            self::Cup => 'Cuban Peso',
            self::Cve => 'Cabo Verde Escudo',
            self::Czk => 'Czech Koruna',
            self::Djf => 'Djibouti Franc',
            self::Dkk => 'Danish Krone',
            self::Dop => 'Dominican Peso',
            self::Dzd => 'Algerian Dinar',
            self::Egp => 'Egyptian Pound',
            self::Ern => 'Nakfa',
            self::Etb => 'Ethiopian Birr',
            self::Eur => 'Euro',
            self::Fjd => 'Fiji Dollar',
            self::Fkp => 'Falkland Islands Pound',
            self::Gbp => 'Pound Sterling',
            self::Gel => 'Lari',
            self::Ghs => 'Ghana Cedi',
            self::Gip => 'Gibraltar Pound',
            self::Gmd => 'Dalasi',
            self::Gnf => 'Guinean Franc',
            self::Gtq => 'Quetzal',
            self::Gyd => 'Guyana Dollar',
            self::Hkd => 'Hong Kong Dollar',
            self::Hnl => 'Lempira',
            self::Htg => 'Gourde',
            self::Huf => 'Forint',
            self::Idr => 'Rupiah',
            self::Ils => 'New Israeli Sheqel',
            self::Inr => 'Indian Rupee',
            self::Iqd => 'Iraqi Dinar',
            self::Irr => 'Iranian Rial',
            self::Isk => 'Iceland Krona',
            self::Jmd => 'Jamaican Dollar',
            self::Jod => 'Jordanian Dinar',
            self::Jpy => 'Yen',
            self::Kes => 'Kenyan Shilling',
            self::Kgs => 'Som',
            self::Khr => 'Riel',
            self::Kmf => 'Comorian Franc',
            self::Kpw => 'North Korean Won',
            self::Krw => 'Won',
            self::Kwd => 'Kuwaiti Dinar',
            self::Kyd => 'Cayman Islands Dollar',
            self::Kzt => 'Tenge',
            self::Lak => 'Lao Kip',
            self::Lbp => 'Lebanese Pound',
            self::Lkr => 'Sri Lanka Rupee',
            self::Lrd => 'Liberian Dollar',
            self::Lsl => 'Loti',
            self::Lyd => 'Libyan Dinar',
            self::Mad => 'Moroccan Dirham',
            self::Mdl => 'Moldovan Leu',
            self::Mga => 'Malagasy Ariary',
            self::Mkd => 'Denar',
            self::Mmk => 'Kyat',
            self::Mnt => 'Tugrik',
            self::Mop => 'Pataca',
            self::Mru => 'Ouguiya',
            self::Mur => 'Mauritius Rupee',
            self::Mvr => 'Rufiyaa',
            self::Mwk => 'Malawi Kwacha',
            self::Mxn => 'Mexican Peso',
            self::Myr => 'Malaysian Ringgit',
            self::Mzn => 'Mozambique Metical',
            self::Nad => 'Namibia Dollar',
            self::Ngn => 'Naira',
            self::Nio => 'Cordoba Oro',
            self::Nok => 'Norwegian Krone',
            self::Npr => 'Nepalese Rupee',
            self::Nzd => 'New Zealand Dollar',
            self::Omr => 'Rial Omani',
            self::Pab => 'Balboa',
            self::Pen => 'Sol',
            self::Pgk => 'Kina',
            self::Php => 'Philippine Peso',
            self::Pkr => 'Pakistan Rupee',
            self::Pln => 'Zloty',
            self::Pyg => 'Guarani',
            self::Qar => 'Qatari Rial',
            self::Ron => 'Romanian Leu',
            self::Rsd => 'Serbian Dinar',
            self::Rub => 'Russian Ruble',
            self::Rwf => 'Rwanda Franc',
            self::Sar => 'Saudi Riyal',
            self::Sbd => 'Solomon Islands Dollar',
            self::Scr => 'Seychelles Rupee',
            self::Sdg => 'Sudanese Pound',
            self::Sek => 'Swedish Krona',
            self::Sgd => 'Singapore Dollar',
            self::Shp => 'Saint Helena Pound',
            self::Sle => 'Leone',
            self::Sos => 'Somali Shilling',
            self::Srd => 'Surinam Dollar',
            self::Ssp => 'South Sudanese Pound',
            self::Stn => 'Dobra',
            self::Svc => 'El Salvador Colon',
            self::Syp => 'Syrian Pound',
            self::Szl => 'Lilangeni',
            self::Thb => 'Baht',
            self::Tjs => 'Somoni',
            self::Tmt => 'Turkmenistan New Manat',
            self::Tnd => 'Tunisian Dinar',
            self::Top => 'Pa’anga',
            self::Try => 'Turkish Lira',
            self::Ttd => 'Trinidad and Tobago Dollar',
            self::Twd => 'New Taiwan Dollar',
            self::Tzs => 'Tanzanian Shilling',
            self::Uah => 'Hryvnia',
            self::Ugx => 'Uganda Shilling',
            self::Usd => 'US Dollar',
            self::Uyu => 'Peso Uruguayo',
            self::Uzs => 'Uzbekistan Sum',
            self::Ved => 'Bolívar Soberano',
            self::Ves => 'Bolívar Soberano',
            self::Vnd => 'Dong',
            self::Vuv => 'Vatu',
            self::Wst => 'Tala',
            self::Xaf => 'CFA Franc BEAC',
            self::Xcd => 'East Caribbean Dollar',
            self::Xcg => 'Caribbean Guilder',
            self::Xof => 'CFA Franc BCEAO',
            self::Xpf => 'CFP Franc',
            self::Yer => 'Yemeni Rial',
            self::Zar => 'Rand',
            self::Zmw => 'Zambian Kwacha',
            self::Zwg => 'Zimbabwe Gold',
        };
    }
}
