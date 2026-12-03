<?php

namespace App\Services;

class ArtelynxOperationsStatus
{
    public function read(string $name): ?array
    {
        if (!preg_match('/\A(?:server-health|scheduled-tasks|backup-status|backup-run-\d{8}T\d{9}Z)\.json\z/D',$name)) return null;
        $dir=config('artelynx_operations.status_directory');
        if (!$dir) return null;
        $path=rtrim($dir,'/\\').DIRECTORY_SEPARATOR.$name;
        if (!is_file($path) || !is_readable($path)) return null;
        $data=json_decode((string)@file_get_contents($path,false,null,0,8192),true);
        if (!is_array($data) || !is_string($data['timestamp']??null)) return null;
        try { $age=time()-(new \DateTimeImmutable($data['timestamp']))->getTimestamp(); }
        catch (\Throwable) { return null; }
        if ($age < -60) return null;
        $data['age']=max(0,$age);
        return $data;
    }

    public function scheduledTasks(): ?array
    {
        $data=$this->read('scheduled-tasks.json');
        if (!$data || !is_array($data['tasks']??null)) return null;
        $names=['Artelynx - Systeemprestaties','Artelynx - Databankback-up'];
        $tasks=[];
        foreach ($names as $name) {
            $row=collect($data['tasks'])->first(fn($item)=>is_array($item) && ($item['name']??null)===$name);
            if (!$row) continue;
            $state=in_array($row['state']??null,['Ready','Running','Disabled','Queued','Unknown','NotConfigured'],true) ? $row['state'] : 'Unknown';
            $interval=is_int($row['interval_minutes']??null) && $row['interval_minutes']>=1 && $row['interval_minutes']<=10080 ? $row['interval_minutes'] : null;
            $kind=in_array($row['schedule_kind']??null,['continuous','daily','repeating','once'],true) ? $row['schedule_kind'] : 'unknown';
            $tasks[]=['interval_minutes'=>$interval,'schedule_kind'=>$kind,'frequency_label'=>self::frequencyLabel($interval,$kind),'name'=>$name,'state'=>$state,'last'=>is_string($row['last']??null)?$row['last']:null,'next'=>is_string($row['next']??null)?$row['next']:null,'result'=>is_int($row['result']??null)?$row['result']:null,'missed'=>is_int($row['missed']??null)?$row['missed']:null];
        }
        return ['age'=>$data['age'],'tasks'=>$tasks];
    }

    public static function frequencyLabel(?int $minutes, string $kind): string
    {
        if ($kind==='once') return 'Eenmalig';
        if ($kind==='unknown' || !$minutes) return 'Onbekend';
        if ($kind==='daily') return 'Dagelijks';
        $label=match (true) {
            $minutes===60 => 'Elk uur',
            $minutes===1 => 'Elke minuut',
            $minutes%60===0 => 'Elke '.intdiv($minutes,60).' uur',
            default => 'Elke '.$minutes.' minuten',
        };
        return $label.($kind==='repeating' ? ' (begrensd)' : '');
    }

    public function health(): ?array
    {
        $data=$this->read('server-health.json');
        if (!$data) return null;
        foreach (['cpu_percent','ram_percent','ram_total_mb','ram_free_mb'] as $key) {
            if (!is_numeric($data[$key]??null) || !is_finite((float)$data[$key]) || $data[$key]<0) return null;
        }
        if ($data['cpu_percent']>100 || $data['ram_percent']>100 || $data['ram_free_mb']>$data['ram_total_mb']) return null;
        return array_intersect_key($data,array_flip(['timestamp','age','cpu_percent','ram_percent','ram_total_mb','ram_free_mb']));
    }

    public function healthHistory(int $hours = 24): array
    {
        $hours = in_array($hours,[24,168,720],true) ? $hours : 24;
        $dir=config('artelynx_operations.status_directory');
        if (!$dir) return [];
        $cutoff=time()-$hours*3600;
        $bucketSeconds=$hours===24 ? 900 : ($hours===168 ? 7200 : 21600);
        $groups=[];
        for ($day=0; $day<=ceil($hours/24); $day++) {
            $path=rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'health-history-'.gmdate('Y-m-d',time()-$day*86400).'.jsonl';
            if (!is_file($path) || !is_readable($path)) continue;
            $handle=@fopen($path,'rb');
            if (!$handle) continue;
            try {
                // A normal minute-sampled day is under 500 KiB.
                $size=fstat($handle)['size']??0;
                if ($size>1048576) { fseek($handle,$size-1048576); fgets($handle); }
                while (($line=fgets($handle,4096))!==false) {
                    $row=json_decode($line,true);
                    if (!is_array($row) || !is_string($row['timestamp']??null)) continue;
                    try { $at=(new \DateTimeImmutable($row['timestamp']))->getTimestamp(); }
                    catch (\Throwable) { continue; }
                    if ($at<$cutoff || $at>time()+60) continue;
                    foreach (['cpu_percent','ram_percent'] as $key) {
                        if (!is_numeric($row[$key]??null) || !is_finite((float)$row[$key]) || $row[$key]<0 || $row[$key]>100) continue 2;
                    }
                    $bucket=intdiv($at,$bucketSeconds)*$bucketSeconds;
                    $groups[$bucket]??=['count'=>0,'cpu'=>0,'ram'=>0,'disk_sum'=>0,'disk_count'=>0];
                    $groups[$bucket]['count']++;
                    $groups[$bucket]['cpu']+=(float)$row['cpu_percent'];
                    $groups[$bucket]['ram']+=(float)$row['ram_percent'];
                    if (is_numeric($row['disk_free_gb']??null) && is_finite((float)$row['disk_free_gb']) && $row['disk_free_gb']>=0) {
                        $groups[$bucket]['disk_sum']+=(float)$row['disk_free_gb'];
                        $groups[$bucket]['disk_count']++;
                    }
                }
            } finally { fclose($handle); }
        }
        ksort($groups);
        $result=[];
        foreach ($groups as $at=>$g) {
            $result[]=['at'=>$at,'count'=>$g['count'],'cpu'=>round($g['cpu']/$g['count'],1),'ram'=>round($g['ram']/$g['count'],1),'disk'=>$g['disk_count'] ? round($g['disk_sum']/$g['disk_count'],2) : null];
        }
        return $result;
    }

    public function backup(string $name='backup-status.json'): ?array
    {
        $data=$this->read($name);
        if (!$data || !in_array($data['local']??null,['ok','failed'],true)
            || !in_array($data['external']??null,['ok','failed','not_configured'],true)
            || !is_numeric($data['bytes']??null) || $data['bytes']<0) return null;
        if (!is_string($data['file']??null) || !preg_match('/\Aartelynx-\d{8}T\d{9}Z\.sql\.gpg\z/D',$data['file'])) unset($data['file']);
        if (!is_numeric($data['duration_seconds']??null) || !is_finite((float)$data['duration_seconds']) || $data['duration_seconds']<0) unset($data['duration_seconds']);
        return array_intersect_key($data,array_flip(['timestamp','age','local','external','bytes','file','duration_seconds']));
    }

    public function history(): array
    {
        $dir=config('artelynx_operations.status_directory');
        if (!$dir) return [];
        $files=glob(rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'backup-run-*.json')?:[];
        rsort($files,SORT_STRING);
        $rows=[];
        foreach(array_slice($files,0,800) as $path) {
            $row=$this->backup(basename($path));
            if($row) $rows[]=$row;
        }
        return $rows;
    }
}
