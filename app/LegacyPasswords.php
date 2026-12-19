<?php
declare(strict_types=1);
namespace Edaps;

/** Verify imported WordPress hashes, then upgrade them on a successful login. */
final class LegacyPasswords {
    private const ALPHABET='./0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public static function verify(string $password,string $stored): bool {
        if (strlen($password)>4096) return false;
        if (str_starts_with($stored,'$wp$')) {
            $prepared=base64_encode(hash_hmac('sha384',$password,'wp-sha384',true));
            return password_verify($prepared,substr($stored,3));
        }
        if (str_starts_with($stored,'$P$') || str_starts_with($stored,'$H$')) {
            if (strlen($stored)!==34) return false;
            $log=strpos(self::ALPHABET,$stored[3]);
            if ($log===false || $log<7 || $log>30) return false;
            $salt=substr($stored,4,8);
            $digest=md5($salt.$password,true);
            for ($i=0,$count=1<<$log;$i<$count;$i++) $digest=md5($digest.$password,true);
            return hash_equals($stored,substr($stored,0,12).self::encode64($digest));
        }
        return false;
    }

    private static function encode64(string $input): string {
        $output='';$count=strlen($input);$i=0;
        do {
            $value=ord($input[$i++]);
            $output.=self::ALPHABET[$value&63];
            if ($i<$count) $value|=ord($input[$i])<<8;
            $output.=self::ALPHABET[($value>>6)&63];
            if ($i++ >= $count) break;
            if ($i<$count) $value|=ord($input[$i])<<16;
            $output.=self::ALPHABET[($value>>12)&63];
            if ($i++ >= $count) break;
            $output.=self::ALPHABET[($value>>18)&63];
        } while ($i<$count);
        return $output;
    }
}
