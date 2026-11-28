<?php
declare(strict_types=1);
require_once __DIR__.'/Guard.php';

class JVWLEDLightControl extends IPSModuleStrict
{
    private const GATE='{8193BC5B-9A6A-48A3-A70C-B69A73472328}';
    private const AMPEL='{AF82C291-662E-46F8-99AE-3CD478B1EB5D}';
    private const LIB='{CA932BF7-2B80-429B-9FC7-D7DC85FBF607}';
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyInteger('GateInstance',0);
        $this->RegisterPropertyInteger('AmpelInstance',0);
        $this->RegisterPropertyString('FrontIP','192.168.103.91');
        $this->RegisterPropertyString('RearIP','192.168.103.92');
        $this->RegisterPropertyString('FrontMAC','8c8c290df2ec');
        $this->RegisterPropertyString('RearMAC','007007c90d6c');
        $this->RegisterAttributeString('Subscriptions','[]');
        $this->RegisterAttributeString('Last','');
        $this->RegisterAttributeString('ProbeData','');
        $this->SetVisualizationType(1);
    }
    private function instance(string $property,string $type): int
    {
        $ids=IPS_GetInstanceListByModuleID($type);
        $id=$this->ReadPropertyInteger($property);
        return $id>0?(in_array($id,$ids,true)?$id:0):(count($ids)===1?(int)$ids[0]:0);
    }
    private function boolID(int $id): bool
    {
        return $id>0&&IPS_VariableExists($id)&&IPS_GetVariable($id)['VariableType']===VARIABLETYPE_BOOLEAN;
    }
    private function local(): array
    {
        $s=['configuration'=>false,'version'=>'','enabled'=>false,'online'=>false,'signal'=>null,
            'moving'=>null,'relayIdle'=>null,'endValid'=>false,'warning'=>null,'ampelStatus'=>null];
        $ids=[];
        $s['gateInstance']=0; $s['ampelInstance']=0; $s['build']=null; $s['position']=null; $s['inputs']=[]; $s['mapping']=[]; $s['error']='';
        try {
            $amp=$this->instance('AmpelInstance',self::AMPEL);
            $gate=$this->instance('GateInstance',self::GATE);
            // Use the explicitly assigned amp signal to disambiguate multiple gate instances.
            if(!$gate&&$amp&&$this->ReadPropertyInteger('GateInstance')===0){
                $source=(int)IPS_GetProperty($amp,'SignalVariable');
                if($source>0&&IPS_VariableExists($source)){
                    $parent=IPS_GetParent($source);
                    if(in_array($parent,IPS_GetInstanceListByModuleID(self::GATE),true)
                        &&IPS_GetObjectIDByIdent('Signal',$parent)===$source) $gate=$parent;
                }
            }
            $s['gateInstance']=$gate;$s['ampelInstance']=$amp;
            if(!$gate||!$amp){$s['error']='Tor- oder Ampelinstanz nicht eindeutig';return [$s,$ids];}
            $lib=IPS_GetLibrary(self::LIB); $s['build']=$lib['Build']??null;$s['version']=(string)($lib['Version']??'');
            $sig=IPS_GetObjectIDByIdent('Signal',$gate);
            $pos=IPS_GetObjectIDByIdent('Position',$gate);
            $warn=IPS_GetObjectIDByIdent('Hinweis',$gate);
            $status=IPS_GetObjectIDByIdent('AmpelStatus',$amp);
            $ids=[$sig,$pos,$warn,$status];
            $s['mapping']=['Signal'=>$sig,'Position'=>$pos,'Hinweis'=>$warn,'AmpelStatus'=>$status];
            $p=[];
            foreach(['OnlineVariable','MotionOnlineVariable','MotionOpenVariable','MotionCloseVariable',
                'EndOpenVariable','EndCloseVariable','RelayOpenVariable','RelayCloseVariable','RelayStopVariable'] as $k){
                $p[$k]=(int)IPS_GetProperty($gate,$k);
                $s['mapping'][$k]=$p[$k];
                if(!$this->boolID($p[$k])){$s['inputs'][$k]=null;continue;}
                $ids[]=$p[$k];
                $s['inputs'][$k]=GetValueBoolean($p[$k]);
            }
            $s['signal']=GetValueInteger($sig);$s['warning']=GetValueString($warn);$s['ampelStatus']=GetValueString($status);$s['position']=GetValueString($pos);
            if(in_array(null,$s['inputs'],true)||count(array_unique($p))!==count($p)){
                $s['error']='Ungültige oder doppelte Eingangs-/Relaiszuordnung';return [$s,$ids];
            }
            $configured=(int)IPS_GetProperty($amp,'SignalVariable');
            $s['configuration']=($configured===$sig||($configured===0&&count(IPS_GetInstanceListByModuleID(self::GATE))===1))
                &&(int)IPS_GetProperty($amp,'GateOnlineVariable')===$p['OnlineVariable']
                &&IPS_GetProperty($gate,'MotionFeedbackEnabled')===true
                &&IPS_GetInstance($gate)['InstanceStatus']===102&&IPS_GetInstance($amp)['InstanceStatus']===102;
            $s['enabled']=IPS_GetProperty($amp,'EnableAmpel')===true&&IPS_GetProperty($amp,'UseLocalWatchdog')===true;
            $s['online']=GetValueBoolean($p['OnlineVariable'])&&GetValueBoolean($p['MotionOnlineVariable']);
            $s['moving']=GetValueBoolean($p['MotionOpenVariable'])||GetValueBoolean($p['MotionCloseVariable']);
            $s['relayIdle']=!GetValueBoolean($p['RelayOpenVariable'])&&!GetValueBoolean($p['RelayCloseVariable'])&&GetValueBoolean($p['RelayStopVariable']);
            $s['signal']=GetValueInteger($sig);$s['warning']=GetValueString($warn);$s['ampelStatus']=GetValueString($status);
            $a=GetValueBoolean($p['EndOpenVariable']);$b=GetValueBoolean($p['EndCloseVariable']);$position=GetValueString($pos);
            $s['endValid']=JVWLGuard::endValid($a,$b,$position);
        } catch(Throwable $e){$s['configuration']=false;$s['error']=$e->getMessage();}
        return [$s,$ids];
    }
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->RegisterVariableString('Status','Status',[],0);
        $this->RegisterVariableString('Diagnose','Diagnose',[],1);
        $this->WriteAttributeString('ProbeData','');
        $old=json_decode($this->ReadAttributeString('Subscriptions'),true)?:[];
        [, $ids]=$this->local();
        foreach(array_unique(array_merge($old,$ids)) as $id) if($id>0) $this->UnregisterMessage($id,VM_UPDATE);
        foreach(array_unique($ids) as $id) if($id>0&&IPS_VariableExists($id)) $this->RegisterMessage($id,VM_UPDATE);
        $this->WriteAttributeString('Subscriptions',json_encode(array_values(array_unique($ids))));
        $this->RegisterMessage(0,IPS_KERNELSTARTED);
        $this->publish();
    }
    public function MessageSink(int $TimeStamp,int $SenderID,int $Message,array $Data): void
    {
        if($Message===IPS_KERNELSTARTED){$this->ApplyChanges();return;}
        if($Message===VM_UPDATE) $this->publish();
    }
    private function snapshot(): array
    {
        [$s]=$this->local();$reason=JVWLGuard::reason($s);
        return ['reason'=>$reason,'local'=>$s,'probe'=>json_decode($this->ReadAttributeString('ProbeData'),true),
            'mode'=>'Nur Lesen','writeEnabled'=>false];
    }
    private function publish(): void
    {
        $s=$this->snapshot();
        if($s['reason']!==''&&$s['probe']!==null){$this->WriteAttributeString('ProbeData','');$s['probe']=null;}
        $status=$s['reason']===''?'Diagnose möglich – Schreibzugriff gesperrt':$s['reason'].' – gesperrt';
        if($this->GetValue('Status')!==$status) $this->SetValue('Status',$status);
        $json=json_encode($s,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if($json!==$this->ReadAttributeString('Last')){
            $this->WriteAttributeString('Last',$json);
            if($this->GetValue('Diagnose')!==$json) $this->SetValue('Diagnose',$json);
            $this->UpdateVisualizationValue($json);
        }
    }
    /** The only network path in this build. Explicit GET; no redirects/proxy; never writes. */
    public function Probe(): void
    {
        // Refresh assignments in case an instance was created or reconfigured later.
        $this->ApplyChanges();
        $this->WriteAttributeString('ProbeData','');
        [$s]=$this->local();
        if(JVWLGuard::reason($s)!==''||!function_exists('curl_init')){$this->publish();return;}
        $out=[];$ips=[];$macs=[];
        foreach(['Front','Rear'] as $side){
            $ip=$this->ReadPropertyString($side.'IP');$mac=strtolower($this->ReadPropertyString($side.'MAC'));
            if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)||!preg_match('/^[0-9a-f]{12}$/D',$mac)
                ||in_array($ip,$ips,true)||in_array($mac,$macs,true)){$this->publish();return;}
            $ips[$side]=$ip;$macs[$side]=$mac;
        }
        foreach($ips as $side=>$ip){
            [$now]=$this->local();if(JVWLGuard::reason($now)!==''){$this->publish();return;}
            $ch=curl_init('http://'.$ip.'/json/si');
            if($ch===false){$this->publish();return;}
            curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT_MS=>100,CURLOPT_TIMEOUT_MS=>250,CURLOPT_NOSIGNAL=>true]);
            try{$raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);}
            finally{curl_close($ch);}
            $doc=is_string($raw)&&$code===200&&strlen($raw)<=65536?json_decode($raw,true):null;
            $out[$side]=is_array($doc)?JVWLGuard::parse($doc,$macs[$side]):null;
        }
        [$now]=$this->local();
        if(JVWLGuard::reason($now)==='') $this->WriteAttributeString('ProbeData',json_encode(['at'=>time(),'devices'=>$out]));
        $this->publish();
    }
    public function RequestAction(string $Ident,mixed $Value): void
    {
        if($Ident==='Probe'&&$Value===true){$this->Probe();return;}
        throw new InvalidArgumentException('Diagnoseversion: Schreibzugriffe nicht implementiert');
    }
    public function GetVisualizationTile(): string
    {
        $html=file_get_contents(__DIR__.'/module.html');
        return str_replace('__INITIAL__',json_encode($this->snapshot(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE),$html);
    }
}
