<?php
declare(strict_types=1);
define('JVWL_COMPAT_HARNESS',true);
require __DIR__.'/central_off_sim.php';
mt_srand(126125);
$hash=hash_init('sha256');$commands=0;$assertions=0;
function insist(bool $ok,string $label):void{global $assertions;$assertions++;if(!$ok)throw new RuntimeException($label);}
foreach(range(1,80) as $scenario){
 resetGlobals();$m=new RgbSim();
 $m->s['version']='1.2.23';$m->s['build']=29;
 $m->devices['Front']['on']=($scenario%2===0);$m->devices['Rear']['on']=($scenario%3===0);
 $m->a['Linked']=($scenario%5===0);
 $m->Probe();
 for($i=0;$i<80;$i++){
  $op=['main','power','brightness','rgb','white','copy','link'][mt_rand(0,6)];
  $side=['Front','Rear','Both'][mt_rand(0,2)];
  if($op==='main')$side='Both';
  $value=match($op){
   'main','power','link'=>(bool)mt_rand(0,1),
   'brightness'=>mt_rand(1,255),'rgb'=>[mt_rand(0,255),mt_rand(0,255),mt_rand(0,255)],
   'white'=>mt_rand(0,255),default=>null};
  $mode=['','','','','','','','offline','writeIgnored','startDuringGet','startDuringPost','timeout'][mt_rand(0,11)];
  // Restore normal fixture state after a simulated outage, without replay.
  $m->s['signal']=0;$m->s['moving']=false;$m->s['relayIdle']=true;
  if($m->a['Fault']!==''){$m->a['Fault']='';$m->Probe();}
  $m->mode='';if($i%4===0||$m->a['ProbeData']==='')$m->Probe();
  $m->mode=$mode;
  $token=$m->uiToken();
  if($i%13===0)$token='stale';
  if($i%17===0){$m->s['signal']=3;$m->s['moving']=true;}
  $m->posts=[];$m->reads=0;
  $m->uiAction(json_encode(['op'=>$op,'side'=>$side,'value'=>$value,'token'=>$token]));
  insist($locks===[],'semaphore leak scenario '.$scenario.' step '.$i);
  insist(count($m->posts)<=2,'unexpected write replay');
  $p=json_decode($m->a['ProbeData'],true);
  // Exclude timestamps, random revisions and new central-only observation.
  $result=[$scenario,$i,$op,$side,$value,$mode,$m->devices,$m->posts,$m->reads,$m->a['Linked'],
      $m->a['PowerMemory'],$m->a['Fault'],$m->a['Notice']??'',is_array($p)?($p['devices']??null):null];
  hash_update($hash,json_encode($result,JSON_THROW_ON_ERROR)."\n");$commands++;
 }
}
echo json_encode(['commands'=>$commands,'assertions'=>$assertions,'digest'=>hash_final($hash)],JSON_THROW_ON_ERROR)."\n";
