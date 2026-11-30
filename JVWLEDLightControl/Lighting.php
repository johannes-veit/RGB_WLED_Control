<?php
declare(strict_types=1);
/** Pure planner. All payloads constructed from typed, whitelisted primitives. */
final class JVWLLighting
{
    public static function usable(array $d): bool
    {
        foreach(['Front','Rear'] as $side){
            $s=$d[$side]??null;
            if(!is_array($s)||($s['fx']??null)!==0||($s['pl']??null)!==-1||
                ($s['live']??null)!==false||($s['night']??null)!==false||($s['segmentOn']??null)!==true||
                ($s['udp']??null)!==['send'=>false,'sgrp'=>0,'rgrp'=>0])return false;
        }
        return true;
    }
    /** Compare commanded properties, not incidental firmware-normalized state. */
    public static function matches(array $actual,array $expected,array $bodies): bool
    {
        if(!self::usable($actual))return false;
        foreach($bodies as $side=>$body){
            $a=$actual[$side];$e=$expected[$side];
            if($a['on']!==$e['on']||$a['bri']!==$e['bri'])return false;
            if(isset($body['seg'])){
                if($a['col']!==$e['col'])return false;
                // CCT only affects white light; firmware may round its 8-bit value.
                if($e['col'][3]>0&&abs($a['cct']-$e['cct'])>1)return false;
            }
        }
        return true;
    }
    public static function plan(array $d,array $cmd,bool $linked,array $memory): array
    {
        if(!self::usable($d))throw new InvalidArgumentException('WLED nicht im bestätigten statischen Einzelbetrieb');
        $op=$cmd['op']??null;$side=$cmd['side']??null;$value=$cmd['value']??null;
        $after=$d;$next=$memory;
        if($op==='link'){
            if(!is_bool($value))throw new InvalidArgumentException('Ungültiger Sync-Wert');
            return ['after'=>$after,'bodies'=>[],'linked'=>$value,'memory'=>$next];
        }
        if(!in_array($side,['Front','Rear','Both'],true))throw new InvalidArgumentException('Ungültige Zone');
        if($op==='copy'&&($linked||$side==='Both'))throw new InvalidArgumentException('Farbübernahme nur einzeln');
        $targets=$side==='Both'||$linked?['Front','Rear']:[$side];
        if($op==='main'){
            if(!is_bool($value)||$side!=='Both')throw new InvalidArgumentException('Ungültiger Hauptschalter');
            if(!$value){
                $mask=[$d['Front']['on'],$d['Rear']['on']];
                if(in_array(true,$mask,true))$next=$mask;
                foreach($targets as $t)$after[$t]['on']=false;
            }else{
                $mask=$linked?[true,true]:$memory;
                if(count($mask)!==2||!is_bool($mask[0]??null)||!is_bool($mask[1]??null)||!in_array(true,$mask,true))$mask=[true,true];
                $after['Front']['on']=$mask[0];$after['Rear']['on']=$mask[1];
            }
        }else{
            foreach($targets as $t){
                switch($op){
                    case 'power':
                        if(!is_bool($value))throw new InvalidArgumentException('Ungültiger Schaltzustand');
                        $after[$t]['on']=$value;break;
                    case 'brightness':
                        if(!is_int($value)||$value<1||$value>255)throw new InvalidArgumentException('Ungültige Helligkeit');
                        $after[$t]['bri']=$value;break;
                    case 'rgb':
                        if(!is_array($value)||!array_is_list($value)||count($value)!==3)throw new InvalidArgumentException('Ungültige Farbe');
                        foreach($value as $v)if(!is_int($v)||$v<0||$v>255)throw new InvalidArgumentException('Ungültige Farbe');
                        $after[$t]['col']=[$value[0],$value[1],$value[2],0];break;
                    case 'white':
                        if(!is_int($value)||$value<0||$value>255)throw new InvalidArgumentException('Ungültiges CCT');
                        $after[$t]['col']=[0,0,0,255];$after[$t]['cct']=$value;break;
                    case 'copy':
                        $src=$t==='Front'?'Rear':'Front';
                        $after[$t]['col']=$d[$src]['col'];$after[$t]['cct']=$d[$src]['cct'];break;
                    default:throw new InvalidArgumentException('Unbekannte Lichtaktion');
                }
            }
        }
        $bodies=[];
        foreach($targets as $t){
            $old=$d[$t];$new=$after[$t];$body=[];
            if($new['on']!==$old['on'])$body['on']=$new['on'];
            if($new['bri']!==$old['bri'])$body['bri']=$new['bri'];
            if($new['col']!==$old['col']||$new['cct']!==$old['cct'])
                $body['seg']=[['id'=>0,'col'=>[$new['col']],'cct'=>$new['cct']]];
            if($body!==[])$bodies[$t]=['on'=>$new['on'],'bri'=>$new['bri'],'tt'=>0,'v'=>true]+$body;
        }
        return ['after'=>$after,'bodies'=>$bodies,'linked'=>$linked,'memory'=>$next];
    }
}
