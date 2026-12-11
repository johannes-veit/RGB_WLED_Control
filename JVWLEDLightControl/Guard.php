<?php
declare(strict_types=1);
/** Pure diagnostic policy. Even a positive result is NOT permission to write. */
final class JVWLGuard
{
    public const FREE = ['Ampel inaktiv – Beleuchtung manuell frei','Ampel beendet – Beleuchtung manuell frei'];
    public static function endValid(bool $open,bool $closed,string $position): bool
    {
        return ($open&&!$closed&&$position==='AUF')||($closed&&!$open&&$position==='ZU');
    }
    public static function versionAllowed(array $s): bool
    {
        return in_array([$s['version']??null,$s['build']??null],
            [['1.2.23',29],['1.2.24',30],['1.2.25',31],['1.2.26',32]],true);
    }
    public static function reason(array $s): string
    {
        if (($s['configuration'] ?? false)!==true) return 'Konfiguration oder Zuordnung ungültig';
        // 1.2.24 changed only the gate tile; 1.2.25 adds an optional central-off
        // interface using the existing manual and watchdog semaphores.
        // 1.2.26 changes only the LCN C1 short action for the sliding gate.
        if (!self::versionAllowed($s)) return 'Ampelversion nicht bestätigt';
        if (($s['enabled'] ?? false)!==true) return 'Ampel/Watchdog nicht aktiv';
        if (($s['online'] ?? false)!==true) return 'Torrückmeldung offline';
        if (($s['signal'] ?? null)!==0) return 'Ampel aktiv oder Signal ungültig';
        if (($s['moving'] ?? null)!==false || ($s['relayIdle'] ?? null)!==true) return 'Fahrt oder Fahrbefehl';
        if (($s['endValid'] ?? false)!==true || ($s['warning'] ?? null)!=='') return 'Endlage oder Torstatus unklar';
        if (!in_array($s['ampelStatus'] ?? null,self::FREE,true)) return 'Ampelfreigabe nicht bestätigt';
        return '';
    }
    public static function parse(array $doc,string $mac): ?array
    {
        $info=$doc['info']??null; $s=$doc['state']??null;
        if (!is_array($info)||!is_array($s)||($info['ver']??null)!=='0.15.0-b7'
            ||strtolower((string)($info['mac']??''))!==$mac
            ||($info['leds']['count']??null)!==1||!is_bool($s['on']??null)
            ||!is_int($s['bri']??null)||$s['bri']<1||$s['bri']>255
            ||!is_array($s['seg']??null)||count($s['seg'])!==1||!is_array($s['seg'][0]??null)
            ||!is_array($s['udpn']??null)) return null;
        $seg=$s['seg'][0];$udp=$s['udpn'];$c=$seg['col'][0]??null;
        if (!is_array($c)||!in_array(count($c),[3,4],true)
            ||!is_int($seg['cct']??null)||$seg['cct']<0||$seg['cct']>255
            ||!is_int($seg['fx']??null)||!is_int($s['pl']??null)
            ||!is_bool($udp['send']??null)||!is_int($udp['sgrp']??null)||!is_int($udp['rgrp']??null)) return null;
        foreach($c as $v) if(!is_int($v)||$v<0||$v>255) return null;
        if(($seg['id']??0)!==0) return null;
        if(count($c)===3)$c[]=0;
        return ['on'=>$s['on'],'bri'=>$s['bri'],'col'=>array_values($c),'cct'=>$seg['cct'],
            'segmentOn'=>($seg['on']??true)===true,'night'=>($s['nl']['on']??false)===true,
            'fx'=>$seg['fx'],'pl'=>$s['pl'],'live'=>($info['live']??false)===true,
            'udp'=>['send'=>$udp['send'],'sgrp'=>$udp['sgrp'],'rgrp'=>$udp['rgrp']]];
    }
}
