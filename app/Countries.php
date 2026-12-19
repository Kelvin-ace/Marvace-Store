<?php
declare(strict_types=1);
namespace Edaps;

final class Countries {
    public static function all(): array {
        static $names=null;
        if ($names!==null) return $names;
        $bundle=\ResourceBundle::create('en','ICUDATA-region');
        $names=[];
        foreach ($bundle['Countries'] as $code=>$label) {
            if (!preg_match('/^[A-Z]{2}$/',$code) || in_array($code,['EU','EZ','UN','QO','ZZ','XA','XB'],true)) continue;
            $names[$code]=(string)$label;
        }
        asort($names,SORT_NATURAL|SORT_FLAG_CASE);
        return $names;
    }
    public static function valid(string $code): bool { return isset(self::all()[$code]); }
}
