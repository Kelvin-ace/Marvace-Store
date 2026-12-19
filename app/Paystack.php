<?php
declare(strict_types=1);
namespace Edaps;

use RuntimeException;

class Paystack {
    private string $secret;
    public function __construct() {
        $this->secret=(string)\env_value('PAYSTACK_SECRET_KEY','');
        if ($this->secret!=='' && \env_value('APP_ENV','local')!=='production' && !str_starts_with($this->secret,'sk_test_')) throw new RuntimeException('Development requires a Paystack test key.');
    }
    public function initialize(string $reference,string $email,int $cents): string {
        $base=rtrim((string)\env_value('APP_URL','http://127.0.0.1:8086'),'/');
        $data=$this->request('POST','/transaction/initialize',['reference'=>$reference,'email'=>$email,'amount'=>$cents,'currency'=>'ZAR','callback_url'=>$base.'/payment/return/']);
        $url=(string)($data['authorization_url']??'');
        $parts=parse_url($url);
        if (($parts['scheme']??'')!=='https' || !preg_match('~(^|\.)paystack\.com$~i',(string)($parts['host']??''))) throw new RuntimeException('Payment provider returned an invalid checkout URL.');
        return $url;
    }
    public function verify(string $reference): array {
        if (!preg_match('/^[A-Za-z0-9.=-]{1,190}$/',$reference)) throw new RuntimeException('Invalid transaction reference.');
        return $this->request('GET','/transaction/verify/'.rawurlencode($reference));
    }
    public function refund(string $transaction,int $amountCents,string $reference,string $reason): array {
        if (!preg_match('/^[A-Za-z0-9.=-]{1,190}$/',$transaction) || !preg_match('/^[A-Za-z0-9_-]{8,64}$/',$reference) || $amountCents<1) throw new RuntimeException('Invalid refund details.');
        return $this->request('POST','/refund',['transaction'=>$transaction,'amount'=>$amountCents,'currency'=>'ZAR','reference'=>$reference,'merchant_note'=>$reason]);
    }
    public function refundStatus(int $providerId): array {
        if ($providerId<1) throw new RuntimeException('Invalid refund ID.');
        return $this->request('GET','/refund/'.$providerId);
    }
    public static function verifyWebhook(string $body,array $headers): bool {
        $newSecret=(string)\env_value('PAYSTACK_WEBHOOK_SECRET','');
        $newHeader=(string)($headers['paystack-signature']??'');
        if ($newSecret!=='' && $newHeader!=='') {
            $timestamp=null;$signatures=[];
            foreach (explode(',',$newHeader) as $part) {
                $part=trim($part);
                if (str_starts_with($part,'t=')) $timestamp=substr($part,2);
                if (str_starts_with($part,'v1=')) { $pieces=explode(':',substr($part,3),2); if (count($pieces)===2) $signatures[]=$pieces[1]; }
            }
            if (!$timestamp || !ctype_digit($timestamp) || abs(time()-(int)$timestamp)>300) return false;
            $expected=hash_hmac('sha512',$timestamp.'.'.$body,$newSecret);
            foreach ($signatures as $signature) if (preg_match('/^[a-f0-9]{128}$/',$signature) && hash_equals($expected,$signature)) return true;
            return false;
        }
        $legacy=(string)($headers['x-paystack-signature']??'');
        $secret=(string)\env_value('PAYSTACK_SECRET_KEY','');
        return $secret!=='' && preg_match('/^[a-f0-9]{128}$/',$legacy) && hash_equals(hash_hmac('sha512',$body,$secret),$legacy);
    }
    private function request(string $method,string $path,?array $payload=null): array {
        if ($this->secret==='') throw new RuntimeException('Payment is not configured.');
        $curl=curl_init('https://api.paystack.co'.$path);
        $options=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$this->secret,'Content-Type: application/json'],CURLOPT_SSL_VERIFYPEER=>true];
        if ($method==='POST') { $options[CURLOPT_POST]=true; $options[CURLOPT_POSTFIELDS]=json_encode($payload,JSON_THROW_ON_ERROR); }
        curl_setopt_array($curl,$options);
        $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
        if (!is_string($body) || $status<200 || $status>=300) throw new RuntimeException('Payment provider is temporarily unavailable.');
        $result=json_decode($body,true);
        if (!is_array($result) || ($result['status']??false)!==true || !is_array($result['data']??null)) throw new RuntimeException('Payment provider returned an unexpected response.');
        return $result['data'];
    }
}
