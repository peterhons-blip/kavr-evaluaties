<?php

namespace App\Services;

class ArtelynxOperationsStatus
{
    public function read(string $name): ?array
    {
        if (!preg_match('/\A(?:server-health|backup-status|backup-run-\d{8}T\d{9}Z)\.json\z/D',$name)) return null;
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

    public function backup(string $name='backup-status.json'): ?array
    {
        $data=$this->read($name);
        if (!$data || !in_array($data['local']??null,['ok','failed'],true)
            || !in_array($data['external']??null,['ok','failed','not_configured'],true)
            || !is_numeric($data['bytes']??null) || $data['bytes']<0) return null;
        if (!is_string($data['file']??null) || !preg_match('/\Aartelynx-\d{8}T\d{9}Z\.sql\.gpg\z/D',$data['file'])) unset($data['file']);
        return array_intersect_key($data,array_flip(['timestamp','age','local','external','bytes','file']));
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
