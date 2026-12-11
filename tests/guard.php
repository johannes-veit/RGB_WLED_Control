<?php
declare(strict_types=1);
require __DIR__.'/../JVWLEDLightControl/Guard.php';
$good=['configuration'=>true,'version'=>'1.2.23','build'=>29,'enabled'=>true,'online'=>true,'signal'=>0,'moving'=>false,'relayIdle'=>true,'endValid'=>true,'warning'=>'','ampelStatus'=>JVWLGuard::FREE[0]];
function check(bool $ok):void{if(!$ok)throw new RuntimeException('Test failed');}
check(JVWLGuard::reason($good)==='');
foreach ([['1.2.23',29],['1.2.24',30],['1.2.25',31],['1.2.24',29],['1.2.25',30],['1.2.26',32],['1.2.26',31],['1.2.27',33]] as [$version,$build]) {
    $candidate=$good;$candidate['version']=$version;$candidate['build']=$build;
    check((JVWLGuard::reason($candidate)==='')===in_array([$version,$build],[['1.2.23',29],['1.2.24',30],['1.2.25',31],['1.2.26',32]],true));
    $candidate['signal']=1;check(JVWLGuard::reason($candidate)!=='');
}
$current=$good;$current['version']='1.2.26';$current['build']=32;
foreach(['configuration'=>false,'enabled'=>false,'online'=>false,'signal'=>1,'moving'=>true,'relayIdle'=>false,'endValid'=>false,'warning'=>'Status unklar','ampelStatus'=>'Wiederherstellung ausstehend'] as $key=>$v){
    $bad=$current;$bad[$key]=$v;check(JVWLGuard::reason($bad)!=='');
}
check(JVWLGuard::reason($current)==='');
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

require __DIR__.'/../JVWLEDLightControl/Lighting.php';
$a=['on'=>true,'bri'=>120,'col'=>[0,0,255,0],'cct'=>25,'segmentOn'=>true,'night'=>false,'fx'=>0,'pl'=>-1,'live'=>false,'udp'=>['send'=>false,'sgrp'=>0,'rgrp'=>0]];
$b=$a;$b['on']=false;$b['bri']=230;$b['col']=[255,132,0,0];$b['cct']=242;
$d=['Front'=>$a,'Rear'=>$b];
foreach(['Front','Rear'] as $t){
    $p=JVWLLighting::plan($d,['op'=>'copy','side'=>$t],false,[true,false]);$src=$t==='Front'?'Rear':'Front';
    check(count($p['bodies'])===1&&$p['after'][$t]['col']===$d[$src]['col']&&$p['after'][$t]['cct']===$d[$src]['cct']);
    check($p['after'][$t]['on']===$d[$t]['on']&&$p['after'][$t]['bri']===$d[$t]['bri']&&$p['after'][$src]===$d[$src]);
    check(!isset($p['bodies'][$t]['udpn'])&&!isset($p['bodies'][$t]['ps']));
    check(JVWLLighting::plan($p['after'],['op'=>'copy','side'=>$t],false,[true,false])['bodies']===[]);
}
$p=JVWLLighting::plan($d,['op'=>'main','side'=>'Both','value'=>false],false,[true,true]);check($p['memory']===[true,false]);
$q=JVWLLighting::plan($p['after'],['op'=>'main','side'=>'Both','value'=>true],false,$p['memory']);check($q['after']===$d);
check(JVWLLighting::plan($d,['op'=>'link','value'=>true],false,[true,false])['bodies']===[]);
$p=JVWLLighting::plan($d,['op'=>'white','side'=>'Both','value'=>128],true,[true,false]);check(count($p['bodies'])===2&&$p['after']['Front']['col']===[0,0,0,255]&&$p['after']['Rear']['on']===false);
foreach([['op'=>'copy','side'=>'Both'],['op'=>'rgb','side'=>'Front','value'=>[256,0,0]],['op'=>'brightness','side'=>'Front','value'=>0],['op'=>'ps','side'=>'Front','value'=>1]] as $bad){
    $threw=false;try{JVWLLighting::plan($d,$bad,false,[true,true]);}catch(InvalidArgumentException $e){$threw=true;}check($threw);
}
$bad=$d;$bad['Rear']['udp']['send']=true;check(!JVWLLighting::usable($bad));
echo "Lighting planner, copy, link, power memory and input validation OK\n";

$p=JVWLLighting::plan($d,['op'=>'rgb','side'=>'Both','value'=>[112,233,255]],true,[true,false]);
$actual=$p['after'];$actual['Front']['cct']=242;
check(JVWLLighting::matches($actual,$p['after'],$p['bodies']));
$actual['Rear']['col']=[1,2,3,0];check(!JVWLLighting::matches($actual,$p['after'],$p['bodies']));
$p=JVWLLighting::plan($d,['op'=>'white','side'=>'Both','value'=>128],true,[true,false]);
$actual=$p['after'];$actual['Rear']['cct']=129;check(JVWLLighting::matches($actual,$p['after'],$p['bodies']));
$actual['Rear']['cct']=132;check(!JVWLLighting::matches($actual,$p['after'],$p['bodies']));
$actual=$p['after'];$actual['Front']['udp']['send']=true;check(!JVWLLighting::matches($actual,$p['after'],$p['bodies']));
echo "Readback confirmation checks OK\n";
