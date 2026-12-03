#Requires -Version 5.1
[CmdletBinding()]
param(
    [string] $WebRoot,
    [string] $ServerRoot
)

$ErrorActionPreference = 'Stop'
$gamePort = 1707

function Get-NroDirectory([string] $Path, [string] $Label, [string] $Default) {
    if (-not $Path) {
        $Path = Read-Host "$Label [$Default]"
    }
    if (-not $Path) {
        $Path = $Default
    }
    $Path = $Path.Trim().Trim('"')
    if (-not (Test-Path -LiteralPath $Path -PathType Container)) {
        throw "Khong tim thay thu muc $Path. Nhap lai dung duong dan."
    }
    return (Resolve-Path -LiteralPath $Path).Path
}

function Compare-NroFile([string] $Label, [string] $Source, [string] $Target) {
    if (-not (Test-Path -LiteralPath $Source -PathType Leaf)) {
        throw "Thieu tep $Source. Giai nen toan bo goi ZIP vao cung mot thu muc."
    }
    $comparison = 'THIEU TEP'
    if (Test-Path -LiteralPath $Target -PathType Leaf) {
        $reference = (Get-FileHash -LiteralPath $Source -Algorithm SHA256).Hash
        $installed = (Get-FileHash -LiteralPath $Target -Algorithm SHA256).Hash
        $comparison = if ($reference -eq $installed) { 'DUNG BAN TREN DIA' } else { 'KHAC TEP TRONG GOI' }
    }
    Write-Host "[$Label] $comparison - $Target"
}

function Read-NroProperties([string] $Path, [string[]] $Names) {
    $result = @{}
    if (Test-Path -LiteralPath $Path -PathType Leaf) {
        foreach ($line in Get-Content -LiteralPath $Path) {
            if ($line -cmatch '^[ \t]*([A-Za-z][A-Za-z0-9.-]*)[ \t]*(?:[:=][ \t]*|[ \t]+)(.*)$' -and $Matches[1] -cin $Names) {
                $result[$Matches[1]] = $Matches[2].Trim()
            }
        }
    }
    return $result
}

function Get-NroPort($PropertyValue, [int] $Default) {
    if ($null -eq $PropertyValue) {
        return $Default
    }
    if ($PropertyValue -match '^[0-9]{1,5}$' -and [int] $PropertyValue -gt 0 -and [int] $PropertyValue -le 65535) {
        return [int] $PropertyValue
    }
    return 0
}

function Read-NroHttpStatus([int] $Port, [string] $Route, [string] $Header, [string] $Key, [string] $Json) {
    if ($Port -lt 1 -or $Key -cnotmatch '^[a-f0-9]{64}$') {
        return @{ Data = $null; Problem = 'THIEU CONG HOAC KHOA HOP LE' }
    }
    $response = $null
    try {
        $request = [System.Net.WebRequest]::Create("http://127.0.0.1:$Port$Route")
        $request.Proxy = $null
        $request.AllowAutoRedirect = $false
        $request.Method = 'POST'
        $request.Timeout = 3000
        $request.ReadWriteTimeout = 3000
        $request.ContentType = 'application/json'
        $request.Headers[$Header] = $Key
        $payload = [System.Text.Encoding]::ASCII.GetBytes($Json)
        $request.ContentLength = $payload.Length
        $stream = $request.GetRequestStream()
        try {
            $stream.Write($payload, 0, $payload.Length)
        } finally {
            $stream.Dispose()
        }
        $response = $request.GetResponse()
        $reader = [System.IO.StreamReader]::new($response.GetResponseStream())
        try {
            $buffer = [char[]]::new(4097)
            $length = $reader.ReadBlock($buffer, 0, $buffer.Length)
            if ($length -lt 1 -or $length -gt 4096) {
                return @{ Data = $null; Problem = 'PHAN HOI KHONG HOP LE' }
            }
            $data = ConvertFrom-Json -InputObject ([string]::new($buffer, 0, $length))
        } finally {
            $reader.Dispose()
        }
        if ($data.ok -ne $true) {
            return @{ Data = $null; Problem = 'PHAN HOI KHONG HOP LE' }
        }
        return @{ Data = $data; Problem = '' }
    } catch [System.Net.WebException] {
        $failure = $_.Exception
        if ($failure.Response -is [System.Net.HttpWebResponse]) {
            $response = $failure.Response
            return @{ Data = $null; Problem = 'HTTP ' + [int] $response.StatusCode }
        }
        for ($cause = $failure.InnerException; $cause; $cause = $cause.InnerException) {
            if ($cause -is [System.Net.Sockets.SocketException]) {
                return @{ Data = $null; Problem = $cause.SocketErrorCode.ToString() }
            }
        }
        return @{ Data = $null; Problem = $failure.Status.ToString() }
    } catch {
        return @{ Data = $null; Problem = 'KHONG DOC DUOC PHAN HOI' }
    } finally {
        if ($response) {
            $response.Dispose()
        }
    }
}

function Show-NroTcp([int[]] $Ports, [int] $ControlPort) {
    try {
        $listeners = @(Get-NetTCPConnection -State Listen -ErrorAction Stop | Where-Object { $_.LocalPort -in $Ports })
    } catch {
        Write-Host '[TCP] Khong doc duoc bang cong. Mo CMD bang Run as administrator va thu lai.'
        return
    }
    foreach ($port in $Ports) {
        $owners = @($listeners | Where-Object LocalPort -eq $port)
        if (-not $owners) {
            Write-Host "[TCP $port] KHONG CO LISTEN"
        }
        foreach ($owner in $owners) {
            $process = Get-Process -Id $owner.OwningProcess -ErrorAction SilentlyContinue
            $processName = if ($process) { $process.ProcessName } else { '?' }
            Write-Host "[TCP $port] $($owner.LocalAddress) PID=$($owner.OwningProcess) $processName"
            if ($port -eq $ControlPort) {
                $processRecord = Get-CimInstance -ClassName Win32_Process -Filter "ProcessId=$($owner.OwningProcess)" -ErrorAction SilentlyContinue
                if ($processRecord.CommandLine -match '(?i)(?:^|\s)-jar\s+(?:"([^"]+)"|([^\s"]+))') {
                    $jarPath = if ($Matches[1]) { $Matches[1] } else { $Matches[2] }
                    if ((Split-Path -Leaf $jarPath) -ieq 'nro-power.jar') {
                        Write-Host "[JAR DANG CHAY] $jarPath"
                    }
                }
            }
        }
    }
}

try {
    $web = Get-NroDirectory $WebRoot 'Thu muc website dang chay (Admin > Cai dat website > Ket noi)' 'C:\xampp\htdocs\nro'
    $server = Get-NroDirectory $ServerRoot 'Thu muc server chua NroPower' 'C:\Games\RONGTHANONLINE-FULL\server'
    if (-not (Test-Path -LiteralPath (Join-Path $web 'admin\index.php') -PathType Leaf) -or
        -not (Test-Path -LiteralPath (Join-Path $web 'app\core.php') -PathType Leaf)) {
        throw "Thu muc web phai chua admin\index.php va app\core.php: $web"
    }
    if (-not (Test-Path -LiteralPath (Join-Path $server 'nro-hso\config.properties') -PathType Leaf) -or
        -not (Test-Path -LiteralPath (Join-Path $server 'NroPower\run-nro-power.cmd') -PathType Leaf)) {
        throw "Thu muc server phai chua nro-hso\config.properties va NroPower\run-nro-power.cmd: $server"
    }
    Write-Host ''
    Compare-NroFile 'WEB' (Join-Path $PSScriptRoot 'nro\app\server_power.php') (Join-Path $web 'app\server_power.php')
    Compare-NroFile 'JAR' (Join-Path $PSScriptRoot 'GamePower\NroPower\nro-power.jar') (Join-Path $server 'NroPower\nro-power.jar')
    $power = Read-NroProperties (Join-Path $server 'NroPower\nro-power.properties') @('control.port', 'control.key')
    $game = Read-NroProperties (Join-Path $server 'nro-hso\config.properties') @('server.port', 'nro.www.key')
    $ops = Read-NroProperties (Join-Path $server 'nro-web-ops\web-ops.properties') @('server.port', 'nro.www.key')
    foreach ($name in $ops.Keys) {
        $game[$name] = $ops[$name]
    }
    $controllerPort = Get-NroPort $power['control.port'] 17617
    $opsPort = Get-NroPort $game['server.port'] 707

    $control = Read-NroHttpStatus $controllerPort '/v1/status' 'X-NRO-Control-Key' $power['control.key'] '{}'
    $states = @('stopped', 'starting', 'running', 'stopping', 'restarting', 'unready', 'external', 'failed')
    if ($control.Data -and $control.Data.version -eq 1 -and $control.Data.state -cin $states) {
        $controllerBuild = if ($control.Data.build -is [int] -or $control.Data.build -is [long]) { $control.Data.build } else { 1 }
        $runningOpsPort = Get-NroPort $control.Data.ops_port 0
        Write-Host "[NROPOWER] build=$controllerBuild state=$($control.Data.state) ops_port=$runningOpsPort"
        if ($runningOpsPort -gt 0 -and $runningOpsPort -ne $opsPort) {
            Write-Host "[CAU HINH] Java tren dia: server.port=$opsPort. NroPower dang dung $runningOpsPort."
        }
        $block = $control.Data.block
        $reasons = @('game_port', 'ops_port', 'owner_running', 'owner_file', 'probe_failed')
        if ($block -and $block.reason -cin $reasons) {
            $address = if ($block.address -match '^[0-9.]{7,15}$') { $block.address } else { '-' }
            $blockedPort = Get-NroPort $block.port 0
            $pidNumber = if ($block.pid -is [int] -or $block.pid -is [long]) { $block.pid } else { 0 }
            Write-Host "[LY DO KHOA] $($block.reason) address=$address port=$blockedPort PID=$pidNumber"
        }
        if ($control.Data.external_control -eq $true) {
            Write-Host '[CHUYEN PHIEN] Co the khoi dong lai an toan tu web.'
        }
    } else {
        $reason = if ($control.Problem) { $control.Problem } else { 'PHAN HOI KHONG PHAI NROPOWER' }
        Write-Host "[NROPOWER] 127.0.0.1:$controllerPort - $reason"
    }
    $java = Read-NroHttpStatus $opsPort '/internal/nro-www' 'X-NRO-Ops-Key' $game['nro.www.key'] '{"action":"status"}'
    if ($java.Data -and $java.Data.running -is [bool]) {
        Write-Host "[JAVA] 127.0.0.1:$opsPort - OK running=$($java.Data.running) maintenance=$($java.Data.maintenance -eq $true)"
    } else {
        $reason = if ($java.Problem) { $java.Problem } else { 'PHAN HOI KHONG PHAI CAU NOI NRO' }
        Write-Host "[JAVA] 127.0.0.1:$opsPort - $reason"
    }
    Show-NroTcp -Ports @(@($gamePort, $opsPort, $controllerPort) | Where-Object { $_ -gt 0 } | Select-Object -Unique) -ControlPort $controllerPort
    $task = Get-ScheduledTask -TaskName 'NRO Power' -ErrorAction SilentlyContinue
    if ($task) {
        foreach ($taskAction in $task.Actions) {
            Write-Host "[TAC VU NRO POWER] $($task.State) - $($taskAction.WorkingDirectory)"
        }
    }
} catch {
    Write-Host "LOI KIEM TRA: $($_.Exception.Message)"
    exit 1
}
