param(
    [string]$StatusDirectory = 'C:\Artelynx-Status'
)
$ErrorActionPreference = 'Stop'
$cpu = Get-CimInstance Win32_Processor
$os = Get-CimInstance Win32_OperatingSystem
$load = ($cpu | Measure-Object -Property LoadPercentage -Average).Average
$total = [double]$os.TotalVisibleMemorySize
$free = [double]$os.FreePhysicalMemory
if ($total -le 0 -or $null -eq $load) { throw 'No reliable system metrics available.' }
$data = [ordered]@{
    timestamp = [DateTimeOffset]::UtcNow.ToString('o')
    cpu_percent = [math]::Round($load,1)
    ram_percent = [math]::Round(100*($total-$free)/$total,1)
    ram_total_mb = [math]::Round($total/1024,1)
    ram_free_mb = [math]::Round($free/1024,1)
}
$target = Join-Path $StatusDirectory 'server-health.json'
$temp = Join-Path $StatusDirectory ('health-'+[guid]::NewGuid().ToString('N')+'.tmp')
[IO.File]::WriteAllText($temp,($data | ConvertTo-Json -Compress),[Text.UTF8Encoding]::new($false))
try {
    if (Test-Path -LiteralPath $target) { [IO.File]::Replace($temp,$target,[NullString]::Value) }
    else { [IO.File]::Move($temp,$target) }
} finally { if (Test-Path -LiteralPath $temp) { Remove-Item -LiteralPath $temp -Force } }

# Separate bounded daily history; current status remains backward compatible.
$disk = Get-CimInstance Win32_LogicalDisk -Filter "DeviceID='$([IO.Path]::GetPathRoot($StatusDirectory).TrimEnd('\'))'"
if ($disk -and $disk.Size -gt 0) {
    $data.disk_free_gb = [math]::Round($disk.FreeSpace / 1GB, 2)
    $data.disk_total_gb = [math]::Round($disk.Size / 1GB, 2)
}
$history = Join-Path $StatusDirectory ('health-history-'+[DateTime]::UtcNow.ToString('yyyy-MM-dd')+'.jsonl')
[IO.File]::AppendAllText($history, (($data | ConvertTo-Json -Compress)+[Environment]::NewLine), [Text.UTF8Encoding]::new($false))
Get-ChildItem -LiteralPath $StatusDirectory -File -Filter 'health-history-????-??-??.jsonl' |
    Where-Object { $_.Name -match '^health-history-\d{4}-\d{2}-\d{2}\.jsonl$' -and $_.LastWriteTimeUtc -lt [DateTime]::UtcNow.AddDays(-30) } |
    Remove-Item -Force

# Only explicitly named Artelynx tasks; never publish action arguments or credentials.
$names = @('Artelynx - Systeemprestaties','Artelynx - Databankback-up')
$rows = @()
foreach ($name in $names) {
    $task = Get-ScheduledTask -TaskPath '\' -TaskName $name -ErrorAction SilentlyContinue
    if (!$task) { $rows += @{name=$name;state='NotConfigured';last=$null;next=$null;result=$null;missed=$null}; continue }
    $info = Get-ScheduledTaskInfo -InputObject $task
    $last = $null; $next = $null; $result = $null
    if ($info.LastRunTime.Year -gt 2000) { $last=$info.LastRunTime.ToUniversalTime().ToString('o'); $result=[long]$info.LastTaskResult }
    if ($info.NextRunTime.Year -gt 2000) { $next=$info.NextRunTime.ToUniversalTime().ToString('o') }
    # Report only a recognized single time/daily trigger, not task arguments.
    $intervalMinutes = $null
    $scheduleKind = 'unknown'
    $triggers = @($task.Triggers | Where-Object { $_.Enabled -ne $false })
    if ($triggers.Count -eq 1) {
        $trigger = $triggers[0]
        $kind = $trigger.CimClass.CimClassName
        if ($kind -in @('MSFT_TaskTimeTrigger','MSFT_TaskDailyTrigger')) {
            try {
                $repeat = $trigger.Repetition.Interval
                $duration = $trigger.Repetition.Duration
                if ($repeat) {
                    $minutes = [Xml.XmlConvert]::ToTimeSpan([string]$repeat).TotalMinutes
                    if ($minutes -ge 1 -and $minutes -le 10080 -and $minutes -eq [math]::Floor($minutes)) {
                        $intervalMinutes = [int]$minutes
                        $scheduleKind = 'repeating'
                        if ($kind -eq 'MSFT_TaskDailyTrigger' -and !$trigger.EndBoundary -and [int]$trigger.DaysInterval -eq 1 -and $duration -and [Xml.XmlConvert]::ToTimeSpan([string]$duration).TotalDays -eq 1 -and 1440 % $intervalMinutes -eq 0) {
                            $scheduleKind = 'continuous'
                        } elseif ($kind -eq 'MSFT_TaskTimeTrigger' -and !$duration -and !$trigger.EndBoundary) {
                            $scheduleKind = 'continuous'
                        }
                    }
                } elseif ($kind -eq 'MSFT_TaskDailyTrigger' -and [int]$trigger.DaysInterval -eq 1) {
                    $intervalMinutes = 1440
                    $scheduleKind = if ($trigger.EndBoundary) { 'repeating' } else { 'daily' }
                } elseif ($kind -eq 'MSFT_TaskTimeTrigger') {
                    $scheduleKind = 'once'
                }
            } catch { $intervalMinutes = $null; $scheduleKind = 'unknown' }
        }
    }
    $rows += @{name=$name;state=[string]$task.State;last=$last;next=$next;result=$result;missed=[int]$info.NumberOfMissedRuns;interval_minutes=$intervalMinutes;schedule_kind=$scheduleKind}
}
$target = Join-Path $StatusDirectory 'scheduled-tasks.json'
$temp = Join-Path $StatusDirectory ('tasks-'+[guid]::NewGuid().ToString('N')+'.tmp')
$snapshot = @{timestamp=[DateTimeOffset]::UtcNow.ToString('o');tasks=$rows}
[IO.File]::WriteAllText($temp,($snapshot | ConvertTo-Json -Depth 5 -Compress),[Text.UTF8Encoding]::new($false))
try {
    if (Test-Path -LiteralPath $target) { [IO.File]::Replace($temp,$target,[NullString]::Value) }
    else { [IO.File]::Move($temp,$target) }
} finally { if (Test-Path -LiteralPath $temp) { Remove-Item -LiteralPath $temp -Force } }
