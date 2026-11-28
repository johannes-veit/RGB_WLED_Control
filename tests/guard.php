<?php
declare(strict_types=1);
require __DIR__.'/../JVWLEDLightControl/Guard.php';
$good=['configuration'=>true,'version'=>'1.2.23','build'=>29,'enabled'=>true,'online'=>true,'signal'=>0,'moving'=>false,'relayIdle'=>true,'endValid'=>true,'warning'=>'','ampelStatus'=>JVWLGuard::FREE[0]];
function check(bool $ok):void{if(!$ok)throw new RuntimeException('Test failed');}
check(JVWLGuard::reason($good)==='');
foreach($good as $key=>$v){$bad=$good;$bad[$key]=null;check(JVWLGuard::reason($bad)!=='');}
for($i=1;$i<=4;$i++){ $bad=$good;$bad['signal']=$i;check(JVWLGuard::reason($bad)!=='');}
foreach(['Automatik AUS','Tor-Shelly nicht erreichbar; Ampel inaktiv – Beleuchtung manuell frei','Beleuchtung: Wiederherstellung ausstehend'] as $status){$bad=$good;$bad['ampelStatus']=$status;check(JVWLGuard::reason($bad)!=='');}
$d=['info'=>['ver'=>'0.15.0-b7','mac'=>'aabbccddeeff','leds'=>['count'=>1]],'state'=>['on'=>true,'bri'=>128,'seg'=>[['col'=>[[0,0,255,0]],'cct'=>25,'fx'=>0]],'pl'=>-1,'udpn'=>['send'=>false,'sgrp'=>0,'rgrp'=>0]]];
check(JVWLGuard::parse($d,'aabbccddeeff')!==null);check(JVWLGuard::parse($d,'000000000000')===null);
$d['state']['seg'][0]['col'][0][0]=256;check(JVWLGuard::parse($d,'aabbccddeeff')===null);
foreach([false,true] as $open)foreach([false,true] as $closed)foreach(['AUF','ZU','GESTOPPT','LÄUFT AUF','LÄUFT ZU'] as $pos){
    $expected=($open===false&&$closed===true&&$pos==='ZU')||($open===true&&$closed===false&&$pos==='AUF');
    check(JVWLGuard::endValid($open,$closed,$pos)===$expected);
}
$closed=$good;$closed['endValid']=JVWLGuard::endValid(false,true,'ZU');
check(JVWLGuard::reason($closed)==='');
$closed['ampelStatus']=JVWLGuard::FREE[1];check(JVWLGuard::reason($closed)==='');
$closed['signal']=4;check(JVWLGuard::reason($closed)!=='');
echo "Closed/open end-position and diagnostic policy checks OK\n";
