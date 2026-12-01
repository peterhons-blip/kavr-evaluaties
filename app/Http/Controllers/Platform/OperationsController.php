<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\ArtelynxOperationsStatus;
use App\Services\ArtelynxPerformanceLogReader;
use App\Services\ArtelynxDatabaseIndexAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationsController extends Controller
{
    public function performance(Request $request, ArtelynxPerformanceLogReader $reader, ArtelynxDatabaseIndexAudit $audit, ArtelynxOperationsStatus $ops)
    {
        $period = $request->validate(['period'=>['nullable','in:15,60,1440,all,baseline']])['period'] ?? '60';
        $baseline = $request->session()->get('artelynx.performance.baseline');
        if ($period === 'baseline' && !$baseline) $period = '60';
        $rows = [];
        foreach ([now(),now()->subDay()] as $day) {
            $rows = array_merge($rows,$reader->read(storage_path('logs/artelynx-performance-'.$day->format('Y-m-d').'.log')));
        }
        usort($rows,fn($a,$b)=>strcmp($b['at'],$a['at']));
        $rows=array_slice($rows,0,2000);
        if ($period === 'baseline') {
            $rows=array_values(array_filter($rows,fn($row)=>$row['at'] > $baseline));
        } elseif ($period!=='all') {
            $cutoff=now()->subMinutes((int)$period)->format('Y-m-d H:i:s');
            $rows=array_values(array_filter($rows,fn($row)=>$row['at'] >= $cutoff));
        }
        $summary=$reader->summarize($rows);
        $hourly=$reader->hourly($rows);
        $repeated=$reader->repeatedQueries($rows);
        $errors=['4xx'=>0,'5xx'=>0,'unknown'=>0];
        foreach ($rows as $row) {
            if ($row['status']===null) $errors['unknown']++;
            elseif ($row['status']>=500) $errors['5xx']++;
            elseif ($row['status']>=400) $errors['4xx']++;
        }
        $recent=array_slice($rows,0,30);
        $version=$latency=$size=null;
        $inventory=$indexes=$tableSizes=[];
        $databaseError=false;
        $driver=DB::connection()->getDriverName();
        try {
            $start=hrtime(true);
            for($i=0;$i<5;$i++) DB::selectOne('SELECT 1');
            $latency=(hrtime(true)-$start)/1000000/5;
            if(in_array($driver,['mysql','mariadb'],true)) {
                $version=DB::selectOne('SELECT VERSION() AS version')->version;
                $tableSizes=DB::select("SELECT TABLE_NAME AS table_name,TABLE_ROWS AS estimated_rows,COALESCE(DATA_LENGTH,0) AS data_bytes,COALESCE(INDEX_LENGTH,0) AS index_bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY COALESCE(DATA_LENGTH,0)+COALESCE(INDEX_LENGTH,0) DESC");
                $size=array_sum(array_map(fn($t)=>(int)$t->data_bytes+(int)$t->index_bytes,$tableSizes));
                $report=$audit->inspect();
                $inventory=$report['inventory'];
                $indexes=$report['candidates'];
            }
        } catch(\Throwable) { $databaseError=true; }
        $health=$ops->health();
        $disk=@disk_free_space(storage_path());
        $host=config('database.connections.'.config('database.default').'.host');
        $local=in_array($host,['127.0.0.1','localhost','::1'],true);
        return response()->view('platform.operations.performance',compact('rows','summary','hourly','repeated','errors','recent','period','baseline','version','latency','size','inventory','indexes','tableSizes','databaseError','driver','health','disk','local'))
            ->header('Cache-Control','private, no-store');
    }

    public function startBaseline(Request $request)
    {
        $request->session()->put('artelynx.performance.baseline', now()->format('Y-m-d H:i:s'));
        return redirect()->route('platform.operations.performance', ['period'=>'baseline']);
    }

    public function backups(ArtelynxOperationsStatus $ops)
    {
        $backup=$ops->backup();
        $history=$ops->history();
        $successful=count(array_filter($history,fn($row)=>$row['local']==='ok' && $row['external']==='ok'));
        $failed=count(array_filter($history,fn($row)=>$row['local']==='failed' || $row['external']==='failed'));
        return response()->view('platform.operations.backups',compact('backup','history','successful','failed'))
            ->header('Cache-Control','private, no-store');
    }
}
