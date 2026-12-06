<?php
declare(strict_types=1);
require __DIR__.'/../JVWLEDLightControl/Guard.php';
require __DIR__.'/../JVWLEDLightControl/Lighting.php';
require getenv('JVWL_TEST_CONTROL') ?: __DIR__.'/../JVWLEDLightControl/Control.php';
$locks=[];$count=0;$native=[29605=>false,16055=>false];$changed=[29605=>1,16055=>1,21125=>1];$connections=[12345=>102,12346=>102];$rgbInstances=[54139];$snapshotMask=[true,false];$snapshotCalls=0;
function check($ok,$msg){global $count;$count++;if(!$ok)throw new RuntimeException($msg);}
function IPS_SemaphoreEnter($name,$timeout){global $locks;if(isset($locks[$name]))return false;$locks[$name]=true;return true;}
function IPS_SemaphoreLeave($name){global $locks;unset($locks[$name]);}
function IPS_GetInstanceListByModuleID($id){global $rgbInstances;return $rgbInstances;}
function IPS_VariableExists($id){global $changed;return isset($changed[$id]);}
function IPS_GetVariable($id){global $changed;return ['VariableChanged'=>$changed[$id]??0];}
function IPS_GetProperty($id,$name){return ['PowerVariable'=>29605,'RearPowerVariable'=>16055][$name]??0;}
function GetValueBoolean($id){global $native;return $native[$id];}
function IPS_GetParent($id){return [29605=>12345,16055=>12346][$id]??0;}
function IPS_InstanceExists($id){global $connections;return isset($connections[$id]);}
function IPS_GetInstance($id){global $connections;return ['InstanceStatus'=>$connections[$id],'ConnectionID'=>0];}
function IPS_Sleep($ms){}
function JVGA_SetCentralOffSnapshot($id){global $snapshotMask,$snapshotCalls;$snapshotCalls++;return json_encode($snapshotMask);}
function resetGlobals(){global $locks,$native,$changed,$connections,$rgbInstances,$snapshotMask,$snapshotCalls;$locks=[];$native=[29605=>false,16055=>false];$changed=[29605=>1,16055=>1,21125=>1];$connections=[12345=>102,12346=>102];$rgbInstances=[54139];$snapshotMask=[true,false];$snapshotCalls=0;}
class RgbSim {
 use JVWLControl { Manual as public uiAction; }
 public int $InstanceID=54139;
 public array $a=['Fault'=>'','Revision'=>'r','ProbeData'=>'','PowerMemory'=>'[true,true]','CentralObservationEpoch'=>'','CentralObservation'=>'','Linked'=>false];
 public array $s=['configuration'=>true,'version'=>'1.2.25','build'=>31,'enabled'=>true,'online'=>true,'signal'=>0,'moving'=>false,'relayIdle'=>true,'endValid'=>true,'warning'=>'','ampelStatus'=>'Ampel inaktiv – Beleuchtung manuell frei','ampelInstance'=>59684,'mapping'=>['Signal'=>21125]];
 public array $devices=[],$posts=[]; public int $reads=0;public bool $enabled=true;public string $mode='';
 public function __construct(){
  foreach(['Front','Rear'] as $side)$this->devices[$side]=['on'=>true,'bri'=>120,'col'=>[20,40,60,0],'cct'=>25,'segmentOn'=>true,'night'=>false,'fx'=>0,'pl'=>-1,'live'=>false,'udp'=>['send'=>false,'sgrp'=>0,'rgrp'=>0]];
 }
 private function local():array{return [$this->s,[]];}
 private function boolID($id):bool{return in_array($id,[29605,16055],true);}
 private function ReadPropertyBoolean($n){return $this->enabled;}
 private function ReadPropertyString($n){return ['FrontIP'=>'192.168.103.91','RearIP'=>'192.168.103.92','FrontMAC'=>'8c8c290df2ec','RearMAC'=>'007007c90d6c'][$n]??'';}
 private function ReadAttributeString($n){return $this->a[$n]??'';}
 private function WriteAttributeString($n,$v){$this->a[$n]=$v;}
 private function ReadAttributeBoolean($n){return $this->a[$n]??false;}
 private function WriteAttributeBoolean($n,$v){$this->a[$n]=$v;}
 private function publish():void{}
 public function Probe():void{
  if(!IPS_SemaphoreEnter('JVWLManual'.$this->InstanceID,0))return;
  try{$d=$this->readDevices();if(method_exists($this,'storeProbe'))$this->storeProbe($d);else $this->WriteAttributeString('ProbeData',json_encode(['at'=>time(),'seq'=>'baseline','devices'=>$d],JSON_THROW_ON_ERROR));}finally{IPS_SemaphoreLeave('JVWLManual'.$this->InstanceID);}
 }
 public function uiToken():string{return $this->token($this->s);}
 private function exchange(array $sides,array $bodies=[],?array &$httpConfirmed=null):array{
  global $native,$changed;
  if($bodies===[]){
   $this->reads++;$out=$this->devices;
   if($this->mode==='offline')$out['Rear']=null;
   if($this->mode==='startDuringGet'){$this->s['signal']=1;$this->s['moving']=true;$changed[21125]++;}
   if($this->mode==='manualDuringPassiveGet'){
    $this->mode='';$this->uiAction(json_encode(['op'=>'power','side'=>'Front','value'=>false,'token'=>$this->uiToken()]));
   }
   if($this->mode==='nativeDuringGet'){$native[29605]=!$native[29605];$changed[29605]++;}
   return $out;
  }
  foreach($bodies as $side=>$body){
   $this->posts[]=[$side,$body];$httpConfirmed[$side]=$this->mode!=='timeout';
   if($this->mode!=='writeIgnored'){
    $this->devices[$side]['on']=$body['on'];
    $this->devices[$side]['bri']=$body['bri'];
    if(isset($body['seg'])){$this->devices[$side]['col']=$body['seg'][0]['col'][0];$this->devices[$side]['cct']=$body['seg'][0]['cct'];}
   }
  }
  if($this->mode==='unwrittenTurnsOn')$this->devices['Rear']['on']=true;
  if($this->mode==='startDuringPost'){$this->s['signal']=3;$this->s['moving']=true;$changed[21125]++;}
  return [];
 }
}
if(defined('JVWL_COMPAT_HARNESS'))return;
foreach([false,true] as $f)foreach([false,true] as $r)foreach([false,true] as $linked){
 resetGlobals();$m=new RgbSim();$m->a['Linked']=$linked;$m->devices['Front']['on']=$f;$m->devices['Rear']['on']=$r;
 $native=[29605=>!$f,16055=>!$r]; // independently stale
 $before=$m->devices;check($m->CentralOff(59684),'central OFF accepted without old probe');
 check(count($m->posts)===(int)$f+(int)$r,'only lit devices written');
 check(!$m->devices['Front']['on']&&!$m->devices['Rear']['on'],'actual both off');
 check($m->GetCentralLightingState(59684)===0,'direct OFF overrides stale native AN');
 check($m->a['Linked']===$linked,'existing link semantics preserved');
 if($f||$r)check(json_decode($m->a['PowerMemory'],true)===[$f,$r],'same power memory as main switch');
 foreach($m->devices as $side=>$v){$v['on']=$before[$side]['on'];check($v===$before[$side],'no color CCT brightness UDP mutation');}
 $n=count($m->posts);check($m->CentralOff(59684)&&count($m->posts)===$n,'already off no POST');
}
foreach(['writeIgnored','timeout','offline','startDuringGet','startDuringPost'] as $mode){
 resetGlobals();$m=new RgbSim();$m->mode=$mode;
 check(!$m->CentralOff(59684),'reject '.$mode);
 check($m->GetCentralLightingState(59684)===-1,'no false AUS '.$mode);
 check(count($m->posts)=== (in_array($mode,['offline','startDuringGet'])?0:2),'bounded POST '.$mode);
 check($locks===[],'locks released '.$mode);
 if($mode==='timeout')check($m->a['Fault']!=='','latch ambiguous transport');
}
foreach(['disabled','fault','intermediate','wrongAmp','wrongVersion','relay','offlineGate','busy'] as $mode){
 resetGlobals();$m=new RgbSim();$amp=59684;
 if($mode==='disabled')$m->enabled=false;
 if($mode==='fault')$m->a['Fault']='latched';
 if($mode==='intermediate')$m->s['endValid']=false;
 if($mode==='wrongAmp')$amp=12345;
 if($mode==='wrongVersion')$m->s['build']=99;
 if($mode==='relay')$m->s['relayIdle']=false;
 if($mode==='offlineGate')$m->s['online']=false;
 if($mode==='busy')$locks['JVWLManual54139']=true;
 check(!$m->CentralOff($amp)&&$m->posts===[]&&$m->reads===0,'no write or read when '.$mode);
 unset($locks['JVWLManual54139']);
 $m->devices['Front']['on']=true; // later manual ON never triggers deferred OFF
 check($m->posts===[]&&$m->devices['Front']['on'],'no delayed replay');
}
resetGlobals();$m=new RgbSim();$m->Probe();check($m->GetCentralLightingState(59684)===1,'actual ON');
$native[29605]=true;$changed[29605]++;check($m->GetCentralLightingState(59684)===-1,'native change invalidates');
$m->Probe();check($m->GetCentralLightingState(59684)===1,'refresh actual');
$connections[12345]=104;check($m->GetCentralLightingState(59684)===-1,'offline unknown');
$m->InvalidateCentralStatus(59684);$connections[12345]=102;check($m->GetCentralLightingState(59684)===-1,'reconnect cannot resurrect old status');
$m->Probe();check($m->GetCentralLightingState(59684)===1,'reconnect confirmed');
$m->mode='nativeDuringGet';$m->Probe();check($m->GetCentralLightingState(59684)===-1,'concurrent native event invalidates read');
foreach([1,2,3,4] as $signal)foreach([false,true] as $allowed){
 resetGlobals();$m=new RgbSim();$m->s['signal']=$signal;$m->s['moving']=true;$m->enabled=$allowed;
 check($m->CentralOff(59684)===$allowed,'snapshot guard');
 check($snapshotCalls===(int)$allowed&&$m->posts===[]&&$m->reads===0,'signal snapshot no WLED traffic');
 if($allowed)check(json_decode($m->a['PowerMemory'],true)===[true,false],'snapshot power memory');
}
for($i=0;$i<1000;$i++){
 resetGlobals();$m=new RgbSim();$m->devices['Front']['on']=($i%2===0);$m->devices['Rear']['on']=($i%3===0);
 check($m->CentralOff(59684),'burst first OFF');$n=count($m->posts);
 for($j=0;$j<10;$j++)check($m->CentralOff(59684),'repeated explicit OFF');
 check(count($m->posts)===$n&&$locks===[],'no duplicate POST or leaked locks');
}
resetGlobals();$m=new RgbSim();$m->Probe();
check($m->uiAction(json_encode(['op'=>'rgb','side'=>'Front','value'=>[12,34,56],'token'=>$m->uiToken()])),'normal UI RGB still works');
check($m->devices['Front']['col']===[12,34,56,0],'normal UI RGB verified');
// Adversarial regressions: these must hold even when only one side was written.
resetGlobals();$m=new RgbSim();$m->devices['Rear']['on']=false;$m->mode='unwrittenTurnsOn';
$ok=$m->CentralOff(59684);
check(!$ok,'Central OFF must reject if initially-off side is now ON');
check(count($m->posts)===1,'no extra POST to unexpectedly lit side');
resetGlobals();$m=new RgbSim();$m->Probe();$before=$m->a;$token=$m->uiToken();
$m->RefreshCentralStatus(59684);
check($m->uiToken()===$token&&$m->a['ProbeData']===$before['ProbeData']&&$m->a['PowerMemory']===$before['PowerMemory']&&$m->a['Linked']===$before['Linked'],'status read must not modify manual UI state');
check($m->GetCentralLightingState(59684)===1,'passive read status valid');
$m->mode='offline';$m->RefreshCentralStatus(59684);
check($m->GetCentralLightingState(59684)===-1&&$m->a['ProbeData']===$before['ProbeData']&&$m->uiToken()===$token,'passive read failure does not alter UI');
resetGlobals();$m=new RgbSim();$m->devices['Rear']['on']=false;$m->Probe();$m->mode='manualDuringPassiveGet';
$m->RefreshCentralStatus(59684);
check($m->devices['Front']['on']===false&&count($m->posts)===1,'manual ON/OFF not blocked by passive read');
check($m->GetCentralLightingState(59684)===0,'older passive read cannot overwrite newer manual state');
check($locks===[],'passive and manual locks released');
resetGlobals();$m=new RgbSim();$m->Probe();$token=$m->uiToken();$locks['JVWLManual54139']=true;$reads=$m->reads;
$m->RefreshCentralStatus(59684);
check($m->reads===$reads&&$m->uiToken()===$token,'passive read yields to active manual operation');
unset($locks['JVWLManual54139']);
// Regression: ordinary UI actions, not just central OFF.
foreach([false,true] as $linked)foreach(['Front','Rear','Both'] as $side)foreach(['power','brightness','rgb','white'] as $op){
 resetGlobals();$m=new RgbSim();$m->a['Linked']=$linked;$m->devices['Rear']['on']=false;
 $m->Probe();$before=$m->devices;
 $val=match($op){'power'=>false,'brightness'=>177,'rgb'=>[12,34,56],'white'=>201};
 $targets=$linked||$side==='Both'?['Front','Rear']:[$side];
 $expected=$before;
 foreach($targets as $t){
  if($op==='power')$expected[$t]['on']=false;
  elseif($op==='brightness')$expected[$t]['bri']=177;
  elseif($op==='rgb')$expected[$t]['col']=[12,34,56,0];
  else{$expected[$t]['col']=[0,0,0,255];$expected[$t]['cct']=201;}
 }
 check($m->uiAction(json_encode(['op'=>$op,'side'=>$side,'value'=>$val,'token'=>$m->uiToken()])),'ordinary UI '.$op);
 check($m->devices===$expected,'ordinary UI physical result '.$op);
 check($m->a['Linked']===$linked&&$locks===[],'ordinary UI mode and locks '.$op);
}
foreach(['Front','Rear'] as $side){
 resetGlobals();$m=new RgbSim();$m->devices['Rear']['col']=[91,21,6,0];$m->devices['Rear']['cct']=211;$m->devices['Rear']['bri']=230;$m->devices['Rear']['on']=false;$m->Probe();
 $expected=$m->devices;$source=$side==='Front'?'Rear':'Front';
 foreach(['col','cct'] as $key)$expected[$side][$key]=$expected[$source][$key];
 check($m->uiAction(json_encode(['op'=>'copy','side'=>$side,'token'=>$m->uiToken()])),'copy '.$side);
 check($m->devices===$expected,'copy preserves own power and brightness');
 $n=count($m->posts);$reads=$m->reads;
 check($m->uiAction(json_encode(['op'=>'link','value'=>true,'token'=>$m->uiToken()])),'link on');
 check($m->a['Linked']===true&&count($m->posts)===$n&&$m->reads===$reads,'link is local only');
 check(!$m->uiAction(json_encode(['op'=>'copy','side'=>$side,'token'=>$m->uiToken()])),'linked copy refused');
 check($m->uiAction(json_encode(['op'=>'link','value'=>false,'token'=>$m->uiToken()])),'link off');
 check($m->a['Linked']===false&&count($m->posts)===$n,'unlink is local only');
}
foreach([false,true] as $linked)foreach([false,true] as $f)foreach([false,true] as $r){
 resetGlobals();$m=new RgbSim();$m->a['Linked']=$linked;$m->devices['Front']['on']=$f;$m->devices['Rear']['on']=$r;$m->Probe();
 check($m->uiAction(json_encode(['op'=>'main','side'=>'Both','value'=>false,'token'=>$m->uiToken()])),'ordinary main OFF');
 check(!$m->devices['Front']['on']&&!$m->devices['Rear']['on'],'ordinary main both off');
 check($m->uiAction(json_encode(['op'=>'main','side'=>'Both','value'=>true,'token'=>$m->uiToken()])),'ordinary main ON');
 $expected=$linked||(!$f&&!$r)?[true,true]:[$f,$r];
 check([$m->devices['Front']['on'],$m->devices['Rear']['on']]===$expected,'ordinary main power memory');
}
resetGlobals();$m=new RgbSim();$m->Probe();$stale=$m->uiToken();
check($m->uiAction(json_encode(['op'=>'brightness','side'=>'Front','value'=>125,'token'=>$stale])),'initial valid command');
$n=count($m->posts);
check(!$m->uiAction(json_encode(['op'=>'brightness','side'=>'Front','value'=>150,'token'=>$stale]))&&count($m->posts)===$n,'stale UI token still rejected');
foreach([1,2,3,4] as $signal){
 resetGlobals();$m=new RgbSim();$m->Probe();$t=$m->uiToken();$m->s['signal']=$signal;
 check(!$m->uiAction(json_encode(['op'=>'power','side'=>'Both','value'=>true,'token'=>$t]))&&$m->posts===[],'ordinary UI blocked by amp '.$signal);
}
resetGlobals();$m=new RgbSim();$m->Probe();check($m->GetCentralLightingState(59684)===1,'known prior state');
$m->mode='offline';$m->uiAction(json_encode(['op'=>'power','side'=>'Both','value'=>false,'token'=>$m->uiToken()]));
check($m->GetCentralLightingState(59684)===-1,'failed ordinary read must invalidate central observation');
echo "RGB central-off and ordinary UI checks: $count\n";
