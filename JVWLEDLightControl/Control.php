<?php
declare(strict_types=1);
trait JVWLControl
{
    private ?string $lastReadCentralStamp=null;
    private function fixedDevices(): bool
    {
        // JVAmpel 1.2.23 has these exact devices hardcoded. No arbitrary write destinations.
        return $this->ReadPropertyString('FrontIP')==='192.168.103.91' &&
            $this->ReadPropertyString('RearIP')==='192.168.103.92' &&
            strtolower($this->ReadPropertyString('FrontMAC'))==='8c8c290df2ec' &&
            strtolower($this->ReadPropertyString('RearMAC'))==='007007c90d6c';
    }
    private function uniqueOwner(): bool
    {
        return count(IPS_GetInstanceListByModuleID('{25C467B7-0A4F-4EBC-BC8B-4A903F50AE49}'))===1;
    }
    private function token(array $s): string
    {
        $changed=[];
        foreach($s['mapping']??[] as $id)if(IPS_VariableExists($id))$changed[$id]=IPS_GetVariable($id)['VariableChanged']??0;
        return hash('sha256',json_encode([$s,$changed,$this->ReadAttributeString('Revision')],JSON_THROW_ON_ERROR));
    }
    private function newRevision(): void
    {
        $this->WriteAttributeString('Revision',bin2hex(random_bytes(12)));
    }
    /** Parallel requests; no redirects, no retry, no write except the pure planner's bodies. */
    private function exchange(array $sides,array $bodies=[],?array &$httpConfirmed=null): array
    {
        $out=[];$handles=[];$mh=curl_multi_init();
        try{
            foreach($sides as $side){
                if(!in_array($side,['Front','Rear'],true))throw new RuntimeException('Invalid side');
                $ch=curl_init('http://'.$this->ReadPropertyString($side.'IP').'/json/si');
                if($ch===false)throw new RuntimeException('curl init');
                $handles[$side]=$ch;
                $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',
                    CURLOPT_CONNECTTIMEOUT_MS=>isset($bodies[$side])?100:250,CURLOPT_TIMEOUT_MS=>isset($bodies[$side])?250:650,CURLOPT_NOSIGNAL=>true];
                if(isset($bodies[$side]))$opts+=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($bodies[$side],JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json']];
                else $opts[CURLOPT_HTTPGET]=true;
                if(!curl_setopt_array($ch,$opts)||curl_multi_add_handle($mh,$ch)!==CURLM_OK)throw new RuntimeException('curl setup');
            }
            do{
                $code=curl_multi_exec($mh,$running);
                if($code!==CURLM_OK)throw new RuntimeException('curl multi');
                if($running)curl_multi_select($mh,0.01);
            }while($running);
            foreach($handles as $side=>$ch){
                $raw=curl_multi_getcontent($ch);
                if($httpConfirmed!==null)$httpConfirmed[$side]=curl_errno($ch)===0&&curl_getinfo($ch,CURLINFO_HTTP_CODE)===200;
                $doc=is_string($raw)&&strlen($raw)<=65536&&curl_errno($ch)===0&&curl_getinfo($ch,CURLINFO_HTTP_CODE)===200?json_decode($raw,true):null;
                $out[$side]=is_array($doc)?JVWLGuard::parse($doc,strtolower($this->ReadPropertyString($side.'MAC'))):null;
            }
        }finally{
            foreach($handles as $ch){curl_multi_remove_handle($mh,$ch);curl_close($ch);}
            curl_multi_close($mh);
        }
        return $out;
    }
    private function observationStamp(): ?string
    {
        try { [$s]=$this->local();return $this->centralStamp($s); }
        catch(Throwable $e){return null;}
    }
    private function readDevices(): array
    {
        $this->lastReadCentralStamp=null;
        $before=$this->observationStamp();
        try{$devices=$this->exchange(['Front','Rear']);}
        catch(Throwable $e){$this->WriteAttributeString('CentralObservation','');throw $e;}
        $after=$this->observationStamp();
        if($before!==null&&$before===$after)$this->lastReadCentralStamp=$after;
        if($this->lastReadCentralStamp===null||!JVWLLighting::usable($devices))
            $this->WriteAttributeString('CentralObservation','');
        return $devices;
    }
    // Fingerprint of the local permission context and native power feedback.
    // Native values are INVALIDATION signals only, never evidence of AN/AUS.
    private function centralStamp(array $s): ?string
    {
        if(JVWLGuard::reason($s)!==''||!$this->fixedDevices()||!$this->uniqueOwner())return null;
        try{
            $stamp=[$s,$this->ReadAttributeString('CentralObservationEpoch')];$ids=[];
            foreach($s['mapping']??[] as $id)
                if(IPS_VariableExists($id))$stamp[]=[(int)$id,IPS_GetVariable($id)['VariableChanged']??0];
            foreach(['PowerVariable','RearPowerVariable'] as $name){
                $id=(int)IPS_GetProperty((int)$s['ampelInstance'],$name);
                if(!$this->boolID($id)||in_array($id,$ids,true))return null;
                $ids[]=$id;
                $stamp[]=[$id,GetValueBoolean($id),IPS_GetVariable($id)['VariableChanged']??0];
                $parent=IPS_GetParent($id);$seen=[];
                if($parent<=0)return null;
                while($parent>0){
                    if(isset($seen[$parent])||!IPS_InstanceExists($parent))return null;
                    $seen[$parent]=true;$info=IPS_GetInstance($parent);
                    if((int)$info['InstanceStatus']!==102)return null;
                    $stamp[]=[$parent,(int)$info['InstanceStatus']];
                    $parent=(int)$info['ConnectionID'];
                }
            }
            return hash('sha256',json_encode($stamp,JSON_THROW_ON_ERROR));
        }catch(Throwable $e){return null;}
    }
    private function storeProbe(array $devices): void
    {
        $stamp=$this->observationStamp();
        if($stamp!==$this->lastReadCentralStamp)$stamp=null;
        // Keep the established UI probe payload unchanged.
        $this->WriteAttributeString('ProbeData',json_encode(['at'=>time(),'seq'=>bin2hex(random_bytes(12)),
            'devices'=>$devices],JSON_THROW_ON_ERROR));
        $this->storeCentralObservation($devices,$stamp);
    }
    private function storeCentralObservation(array $devices,?string $stamp): void
    {
        if($stamp===null||!JVWLLighting::usable($devices)||
            !is_bool($devices['Front']['on']??null)||!is_bool($devices['Rear']['on']??null)){
            $this->WriteAttributeString('CentralObservation','');
            return;
        }
        $this->WriteAttributeString('CentralObservation',json_encode(['stamp'=>$stamp,
            'state'=>($devices['Front']['on']||$devices['Rear']['on'])?1:0,'at'=>time()],JSON_THROW_ON_ERROR));
    }
    public function GetCentralLightingState(int $AmpelID): int
    {
        [$s]=$this->local();
        if(($s['ampelInstance']??0)!==$AmpelID||$this->ReadAttributeString('Fault')!=='')return -1;
        $p=json_decode($this->ReadAttributeString('CentralObservation'),true);
        $stamp=$this->centralStamp($s);
        if($stamp===null||($p['stamp']??null)!==$stamp||!in_array($p['state']??null,[0,1],true))return -1;
        return $p['state'];
    }
    public function InvalidateCentralStatus(int $AmpelID): void
    {
        [$s]=$this->local();
        if(($s['ampelInstance']??0)===$AmpelID){
            $this->WriteAttributeString('CentralObservationEpoch',bin2hex(random_bytes(12)));
            $this->WriteAttributeString('CentralObservation','');
        }
    }
    public function RefreshCentralStatus(int $AmpelID): void
    {
        // Passive status reads never call Probe(), change its UI token, or hold
        // the manual/write semaphore during network I/O.
        $reader='JVWLCentralRead'.$this->InstanceID;
        $manual='JVWLManual'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($reader,0))return;
        try{
            if(!IPS_SemaphoreEnter($manual,0))return;
            try{
                [$s]=$this->local();$before=$this->centralStamp($s);
                if(($s['ampelInstance']??0)!==$AmpelID||$before===null)return;
                $revision=$this->ReadAttributeString('Revision');
            }finally{IPS_SemaphoreLeave($manual);}
            try{$devices=$this->exchange(['Front','Rear']);}catch(Throwable $e){$devices=[];}
            if(!IPS_SemaphoreEnter($manual,0))return;
            try{
                [$now]=$this->local();$after=$this->centralStamp($now);
                if($revision!==$this->ReadAttributeString('Revision')||
                    ($now['ampelInstance']??0)!==$AmpelID)return;
                $this->storeCentralObservation($devices,$after!==null&&$before===$after?$after:null);
            }finally{IPS_SemaphoreLeave($manual);}
        }catch(Throwable $e){
            // A status-only fault must not affect the manual UI or its guard.
        }finally{IPS_SemaphoreLeave($reader);}
    }
    private function stillAllowed(string $token,int $amp): bool
    {
        [$s]=$this->local();
        return $this->ReadPropertyBoolean('EnableExperimentalWrite')&&$this->ReadAttributeString('Fault')===''&&
            $this->fixedDevices()&&$this->uniqueOwner()&&($s['ampelInstance']??0)===$amp&&
            JVWLGuard::reason($s)===''&&hash_equals($this->token($s),$token);
    }
    /** Explicit central OFF uses the same planner, write guard, locks and readback
     * as the manual main switch. No queued execution or replay. */
    public function CentralOff(int $AmpelID): bool
    {
        if($AmpelID<=0)return false;
        [$s]=$this->local();
        if(($s['ampelInstance']??0)!==$AmpelID)return false;
        if(JVWLGuard::reason($s)==='')return $this->Manual('', $AmpelID);
        // During an actual signal phase only the amp owner can change its
        // saved manual state. Never queue a subsequent physical OFF.
        if(!in_array($s['signal']??null,[1,2,3,4],true))return false;
        $own='JVWLManual'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($own,0))return false;
        try{
            [$now]=$this->local();
            if(($now['ampelInstance']??0)!==$AmpelID ||
                !in_array($now['signal']??null,[1,2,3,4],true) ||
                !$this->ReadPropertyBoolean('EnableExperimentalWrite') ||
                $this->ReadAttributeString('Fault')!=='' ||
                !$this->fixedDevices() || !$this->uniqueOwner() ||
                ($now['configuration']??false)!==true || ($now['enabled']??false)!==true ||
                ($now['online']??false)!==true ||
                !JVWLGuard::versionAllowed($now))return false;
            $mask=json_decode(JVGA_SetCentralOffSnapshot($AmpelID),true);
            if(!is_array($mask)||count($mask)!==2||!is_bool($mask[0]??null)||!is_bool($mask[1]??null))return false;
            if(in_array(true,$mask,true))$this->WriteAttributeString('PowerMemory',json_encode($mask,JSON_THROW_ON_ERROR));
            $this->WriteAttributeString('ProbeData','');
            $this->WriteAttributeString('CentralObservation','');
            $this->WriteAttributeString('Notice','Zentral AUS für Ampel-Rückgabe bestätigt');
            return true;
        }catch(Throwable $e){return false;}
        finally{$this->newRevision();IPS_SemaphoreLeave($own);$this->publish();}
    }

    private function Manual(string $json,int $centralAmp=0): bool
    {
        $own='JVWLManual'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($own,0))return false;
        $issued=false;$httpConfirmed=[];$ampLock=null;$ampHeld=false;
        try{
            [$s]=$this->local();$amp=(int)($s['ampelInstance']??0);
            if($centralAmp>0){
                if($amp!==$centralAmp)throw new RuntimeException('Falsche Ampelzuordnung');
                $cmd=['op'=>'main','side'=>'Both','value'=>false,'token'=>$this->token($s)];
            }else{
                $cmd=json_decode($json,true,16,JSON_THROW_ON_ERROR);
            }
            if(!is_array($cmd)||!is_string($cmd['token']??null))throw new InvalidArgumentException('Ungültiger Befehl');
            $token=$cmd['token'];
            if(!$this->stillAllowed($token,$amp))throw new RuntimeException('Ampelvorrang oder alte Bedienung – Befehl verworfen');
            $previous=json_decode($this->ReadAttributeString('ProbeData'),true)['devices']??[];
            if($centralAmp===0&&!JVWLLighting::usable($previous))throw new RuntimeException('Zuerst Istzustand prüfen');
            $memory=json_decode($this->ReadAttributeString('PowerMemory'),true)?:[true,true];
            // Logical linking is local only, never touches the WLED network.
            if(($cmd['op']??null)==='link'){
                $p=JVWLLighting::plan($previous,$cmd,$this->ReadAttributeBoolean('Linked'),$memory);
                $this->WriteAttributeBoolean('Linked',$p['linked']);
                $this->WriteAttributeString('Notice','Bedienmodus geändert');
                $this->newRevision();return true;
            }
            $fresh=$this->readDevices();
            if(!$this->stillAllowed($token,$amp))throw new RuntimeException('Ampelvorrang – Befehl verworfen');
            if(!JVWLLighting::usable($fresh)){$this->WriteAttributeString('ProbeData','');throw new RuntimeException('WLED-Zustand ungültig oder offline');}
            // Stale displayed state must not turn a deliberate ON into an OFF or copy old data.
            if($centralAmp===0 && $fresh!==$previous && !in_array($cmd['op']??null,['rgb','white','brightness'],true)){
                $this->storeProbe($fresh);
                throw new RuntimeException('Istzustand geändert – bitte Bedienung erneut auslösen');
            }
            $p=JVWLLighting::plan($fresh,$cmd,$this->ReadAttributeBoolean('Linked'),$memory);
            if($p['bodies']!==[]){
                $ampLock='JVWledWatchdog'.$amp;
                $ampHeld=IPS_SemaphoreEnter($ampLock,0);
                if(!$ampHeld||!$this->stillAllowed($token,$amp))throw new RuntimeException('Ampelvorrang – Befehl verworfen');
                // No reads or retries under the shared lock. An HTTP timeout is not proof of cancellation.
                $issued=true;
                $this->WriteAttributeString('CentralObservation','');
                $this->exchange(array_keys($p['bodies']),$p['bodies'],$httpConfirmed);
                IPS_SemaphoreLeave($ampLock);$ampHeld=false;
                if($centralAmp>0&&(count($httpConfirmed)!==count($p['bodies'])||in_array(false,$httpConfirmed,true)))
                    throw new RuntimeException('Zentral AUS: HTTP-Transport nicht bestätigt');
                if(!$this->stillAllowed($token,$amp))throw new RuntimeException('Torstatus während Übertragung geändert');
                // POST replies can be acknowledgments or incomplete state documents.
                // Confirm actual device state by bounded GETs, never replay a POST.
                $confirmed=false;
                foreach([0,80,180,350] as $delay){
                    if($delay>0) IPS_Sleep($delay);
                    if(!$this->stillAllowed($token,$amp))throw new RuntimeException('Ampelvorrang während Rückleseprüfung');
                    $actual=$this->readDevices();
                    if(!$this->stillAllowed($token,$amp))throw new RuntimeException('Torstatus während Rückleseprüfung geändert');
                    if(JVWLLighting::usable($actual)){
                        $this->storeProbe($actual);
                        if(JVWLLighting::matches($actual,$p['after'],$p['bodies'])&&
                            ($centralAmp===0||(($actual['Front']['on']??null)===false&&($actual['Rear']['on']??null)===false))){$confirmed=true;break;}
                    }
                }
                if(!$confirmed)throw new RuntimeException('WLED-Zielzustand nicht bestätigt – Istzustand neu lesen');
                $p['after']=$actual;
            }
            $this->WriteAttributeBoolean('Linked',$p['linked']);
            $this->WriteAttributeString('PowerMemory',json_encode($p['memory'],JSON_THROW_ON_ERROR));
            $this->storeProbe($p['after']);
            $this->WriteAttributeString('Notice','Lichtzustand bestätigt');
            return true;
        }catch(Throwable $e){
            $this->WriteAttributeString('Notice',$e->getMessage());
            if($centralAmp>0){$this->WriteAttributeString('ProbeData','');$this->WriteAttributeString('CentralObservation','');}
            if($issued){
                // A completed HTTP exchange is not an outstanding write. Recover by GET only.
                // Unknown transport outcome remains latched: a delayed POST could defeat the amp.
                $this->WriteAttributeString('ProbeData','');
                $this->WriteAttributeString('CentralObservation','');
                if(count($httpConfirmed)!==count($p['bodies']??[])||in_array(false,$httpConfirmed,true))
                    $this->WriteAttributeString('Fault','Schreibtransport unklar – Testbetrieb gesperrt. Keine automatische Wiederholung.');
            }
            return false;
        }finally{
            if($ampHeld)IPS_SemaphoreLeave($ampLock);
            $this->newRevision();IPS_SemaphoreLeave($own);$this->publish();
        }
    }
    /** Explicit operator acknowledgment; not a replay, not an automatic recovery. */
    public function Acknowledge(): void
    {
        if($this->ReadPropertyBoolean('EnableExperimentalWrite'))return;
        $this->Probe();
        [$s]=$this->local();
        $p=json_decode($this->ReadAttributeString('ProbeData'),true);
        if(JVWLGuard::reason($s)===''&&JVWLLighting::usable($p['devices']??[])&&time()-($p['at']??0)<=3){
            $this->WriteAttributeString('Fault','');$this->newRevision();$this->publish();
        }
    }
}
