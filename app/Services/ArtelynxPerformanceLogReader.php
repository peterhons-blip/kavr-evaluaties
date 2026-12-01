<?php

namespace App\Services;

class ArtelynxPerformanceLogReader
{
    public function read(string $path, int $limit = 2000): array
    {
        $limit = max(1, min(5000, $limit));
        if (!is_file($path) || !is_readable($path)) return [];
        $handle = @fopen($path, 'rb');
        if (!$handle) return [];
        try {
            // At most 4 MiB from the end; never load the whole application log.
            $size = fstat($handle)['size'] ?? 0;
            $offset = max(0, $size - 4 * 1024 * 1024);
            fseek($handle, $offset);
            if ($offset > 0) fgets($handle);
            $tail = stream_get_contents($handle, 4 * 1024 * 1024);
        } finally {
            fclose($handle);
        }
        $rows = [];
        foreach (array_reverse(explode("\n", (string)$tail)) as $line) {
            if (!preg_match('/^\[([0-9-]+ [0-9:]+)\].*?Artelynx request (\{.*\})\s*$/D', $line, $match)) continue;
            $data = json_decode($match[2], true);
            if (!is_array($data)) continue;
            $route = $data['route'] ?? '';
            if (!is_string($route) || !preg_match('/\A[a-zA-Z0-9_.-]{1,120}\z/D', $route)) continue;
            if (str_starts_with($route, 'platform.operations.')) continue;
            foreach (['duration_ms','sql_queries','sql_time_ms','php_memory_peak_mb'] as $field) {
                if (!isset($data[$field]) || !is_numeric($data[$field]) || !is_finite((float)$data[$field]) || $data[$field] < 0) continue 2;
            }
            $queryGroups = [];
            foreach (array_slice((array)($data['query_groups'] ?? []),0,8,true) as $hash=>$group) {
                if (!is_string($hash) || !preg_match('/\A[a-f0-9]{16}\z/D',$hash) || !is_array($group)) continue;
                if (!is_numeric($group['count']??null) || !is_numeric($group['ms']??null) || $group['count']<1 || $group['ms']<0 || !is_finite((float)$group['ms'])) continue;
                $queryGroups[$hash]=['count'=>(int)$group['count'],'ms'=>(float)$group['ms']];
            }
            $rows[] = [
                'at'=>$match[1], 'route'=>$route, 'duration_ms'=>(float)$data['duration_ms'],
                'sql_queries'=>(int)$data['sql_queries'], 'sql_time_ms'=>(float)$data['sql_time_ms'],
                'memory'=>(float)$data['php_memory_peak_mb'], 'query_groups'=>$queryGroups,
                'status'=>isset($data['status']) && is_int($data['status']) && $data['status'] >= 100 && $data['status'] <= 599 ? $data['status'] : null,
            ];
            if (count($rows) >= $limit) break;
        }
        return $rows;
    }

    public function hourly(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $hour = substr($row['at'],0,13).':00';
            $groups[$hour][] = $row;
        }
        ksort($groups);
        $result = [];
        foreach ($groups as $hour=>$items) $result[] = ['hour'=>$hour,'count'=>count($items),'avg'=>array_sum(array_column($items,'duration_ms'))/count($items),'sql'=>array_sum(array_column($items,'sql_time_ms'))/count($items)];
        return $result;
    }

    public function repeatedQueries(array $rows): array
    {
        $groups=[];
        foreach ($rows as $row) {
            foreach ($row['query_groups'] ?? [] as $hash=>$group) {
                if ($group['count'] < 2) continue;
                $key=$row['route'].'|'.$hash;
                $groups[$key] ??= ['route'=>$row['route'],'hash'=>$hash,'requests'=>0,'calls'=>0,'ms'=>0.0,'max_calls'=>0];
                $groups[$key]['requests']++;
                $groups[$key]['calls']+=$group['count'];
                $groups[$key]['ms']+=$group['ms'];
                $groups[$key]['max_calls']=max($groups[$key]['max_calls'],$group['count']);
            }
        }
        usort($groups,fn($a,$b)=>$b['ms'] <=> $a['ms']);
        return array_slice($groups,0,30);
    }

    public function summarize(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) $groups[$row['route']][] = $row;
        $result = [];
        foreach ($groups as $route => $items) {
            $times = array_column($items, 'duration_ms');
            sort($times, SORT_NUMERIC);
            $count = count($times);
            $result[] = [
                'route'=>$route, 'count'=>$count, 'avg'=>array_sum($times)/$count,
                'p95'=>$times[max(0, (int)ceil($count * .95)-1)], 'max'=>max($times),
                'queries'=>array_sum(array_column($items,'sql_queries'))/$count,
                'sql'=>array_sum(array_column($items,'sql_time_ms'))/$count,
            ];
        }
        usort($result, fn($a,$b)=>$b['avg'] <=> $a['avg']);
        return $result;
    }
}
