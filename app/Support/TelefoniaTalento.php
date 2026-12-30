<?php

namespace App\Support;

use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;
use Locale;

class TelefoniaTalento
{
    public static function regiones(): array
    {
        $util = PhoneNumberUtil::getInstance();
        $regiones = [];
        foreach ($util->getSupportedRegions() as $iso) {
            $ejemplo = $util->getExampleNumberForType($iso, PhoneNumberType::MOBILE)
                ?? $util->getExampleNumber($iso);
            $regiones[$iso] = [
                'nombre' => Locale::getDisplayRegion('und_'.$iso, 'es'),
                'prefijo' => '+'.$util->getCountryCodeForRegion($iso),
                'ejemplo' => $ejemplo ? $util->format($ejemplo, PhoneNumberFormat::NATIONAL) : '',
            ];
        }

        $orden = new \Collator('es');
        uasort($regiones, fn ($a, $b) => $orden->compare($a['nombre'], $b['nombre']));

        return $regiones;
    }
}
