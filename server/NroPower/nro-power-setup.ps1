#Requires -Version 5.1
[CmdletBinding()]
param(
    [switch] $Check,
    [string] $WebConfig,
    [ValidatePattern('^[\p{L}\p{Nd} _-]{1,80}$')]
    [string] $TaskName = 'NRO Power'
)

$ErrorActionPreference = 'Stop'
$server = Split-Path -Parent $PSScriptRoot
$taskFolder = '\'
$arguments = '-Djava.awt.headless=true -jar NroPower\nro-power.jar'

function Read-NroProperty([string] $Text, [string] $Name) {
    $pattern = '(?m)^[ \t]*' + [regex]::Escape($Name) + '(?:[ \t]*[:=][ \t]*|[ \t]+)([^\r\n]*)'
    $matchesFound = [regex]::Matches($Text, $pattern)
    if ($matchesFound.Count -gt 0) {
        return $matchesFound[$matchesFound.Count - 1].Groups[1].Value.Trim()
    }
}

function Test-NroWebSettings([string] $Path, [int] $Port, [string] $Key) {
    $companion = ($Path -replace '(?i)\.php$','') + '.power.php'
    Write-Host "Tep PHP doi chieu: $companion"
    if (-not (Test-Path -LiteralPath $Path -PathType Leaf) -or -not (Test-Path -LiteralPath $companion -PathType Leaf)) {
        Write-Warning 'Chua tim thay cau hinh PHP. Neu web dung thu muc khac, lay duong dan trong Cai dat website > Ket noi, roi dung -WebConfig.'
        return
    }
    $text = Get-Content -LiteralPath $companion -Raw
    $webPort = [regex]::Match($text, "'port'\s*=>\s*(\d+)\s*[,;]")
    $webKey = [regex]::Match($text, "'key'\s*=>\s*'([^']*)'\s*[,;]")
    if (-not $webPort.Success -or -not $webKey.Success) {
        Write-Warning 'Tep PHP dung dinh dang khac mau. So truong port va key voi nro-power.properties theo huong dan.'
    } elseif ($webPort.Groups[1].Value -ne $Port.ToString() -or $webKey.Groups[1].Value -cne $Key) {
        Write-Warning 'Cong hoac khoa trong tep .power.php chua khop voi nro-power.properties. Doi chieu tren may, giu lai khoa da tao.'
    } else {
        Write-Host '[OK] Cong va khoa trong tep .power.php khop.'
    }
}

function Read-NroStatus([int] $Port, [string] $Key) {
    $reply = $null
    try {
        $request = [System.Net.WebRequest]::Create("http://127.0.0.1:$Port/v1/status")
        $request.Proxy = $null
        $request.AllowAutoRedirect = $false
        $request.Method = 'POST'
        $request.Timeout = 2500
        $request.ReadWriteTimeout = 2500
        $request.ContentType = 'application/json'
        $request.Headers['X-NRO-Control-Key'] = $Key
        $payload = [System.Text.Encoding]::ASCII.GetBytes('[]')
        $request.ContentLength = $payload.Length
        $output = $request.GetRequestStream()
        try {
            $output.Write($payload, 0, $payload.Length)
        } finally {
            $output.Dispose()
        }

        $reply = $request.GetResponse()
        $reader = [System.IO.StreamReader]::new($reply.GetResponseStream())
        try {
            $buffer = [char[]]::new(4097)
            $count = $reader.ReadBlock($buffer, 0, $buffer.Length)
            if ($count -eq 0 -or $count -gt 4096) {
                return [pscustomobject] @{ Data = $null; Problem = 'Phan hoi HTTP khong hop le' }
            }
            $status = ConvertFrom-Json -InputObject ([string]::new($buffer, 0, $count))
        } finally {
            $reader.Dispose()
        }
        $states = 'stopped', 'starting', 'running', 'stopping', 'restarting', 'unready', 'external', 'failed'
        if ($status.ok -ne $true -or $status.version -ne 1 -or $status.state -notin $states) {
            return [pscustomobject] @{ Data = $null; Problem = 'Phan hoi khong dung giao thuc NroPower' }
        }
        return [pscustomobject] @{ Data = $status; Problem = '' }
    } catch [System.Net.WebException] {
        $failure = $_.Exception
        if ($failure.Response -is [System.Net.HttpWebResponse]) {
            $reply = $failure.Response
            $result = 'HTTP ' + [int] $reply.StatusCode
        } else {
            $result = $failure.Status.ToString()
            for ($cause = $failure.InnerException; $cause; $cause = $cause.InnerException) {
                if ($cause -is [System.Net.Sockets.SocketException]) {
                    $result = $cause.SocketErrorCode.ToString()
                    break
                }
            }
        }
        return [pscustomobject] @{ Data = $null; Problem = $result }
    } catch {
        return [pscustomobject] @{ Data = $null; Problem = 'Khong doc duoc phan hoi NroPower' }
    } finally {
        if ($null -ne $reply) { $reply.Dispose() }
    }
}

function Show-NroStatus($Probe, [int] $Port) {
    if ($null -eq $Probe.Data) {
        Write-Host "Controller 127.0.0.1:$Port - CHUA PHAN HOI ($($Probe.Problem))"
    } else {
        $labels = @{
            stopped = 'DA TAT - vao web bam Bat game'
            running = 'DANG CHAY'
            external = 'GAME CHAY NGOAI BO DIEU KHIEN - xem muc chuyen phien cu'
            starting = 'DANG BAT GAME'
            stopping = 'DANG TAT GAME'
            restarting = 'DANG KHOI DONG LAI'
            unready = 'JAVA DANG NAP HOAC CHUA SAN SANG'
            failed = 'LENH TRUOC GAP LOI - xem nhat ky'
        }
        Write-Host "[OK] Controller 127.0.0.1:$Port - $($labels[$Probe.Data.state])"
        Write-Host "Cong van hanh Java: $($Probe.Data.ops_port)"
    }
}

function Get-NroJava {
    $java = $null
    if ($env:JAVA_HOME) {
        $candidate = Join-Path $env:JAVA_HOME 'bin\java.exe'
        if (Test-Path -LiteralPath $candidate -PathType Leaf) { $java = $candidate }
    }
    if (-not $java) {
        $command = Get-Command java.exe -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
        if (-not $command) { throw 'Chua tim thay Java. Dat JAVA_HOME hoac PATH cho Java 17 tro len.' }
        $java = $command.Source
    }

    $originalPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = 'Continue'
        $versionInfo = & $java -XshowSettings:properties -version 2>&1 | Out-String
        $javaExit = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $originalPreference
    }
    if ($javaExit -ne 0 -or $versionInfo -notmatch '(?m)^(?:openjdk|java) version "(\d+)') {
        throw "Khong xac dinh duoc phien ban Java o $java."
    }
    if ([int] $Matches[1] -lt 17) { throw "Can Java 17 tro len. Java hien tai: $java" }

    $actualHome = [regex]::Match($versionInfo, '(?m)^[ \t]*java\.home[ \t]*=[ \t]*([^\r\n]+)')
    if ($actualHome.Success) {
        $actualJava = Join-Path $actualHome.Groups[1].Value.Trim() 'bin\java.exe'
        if (Test-Path -LiteralPath $actualJava -PathType Leaf) { $java = $actualJava }
    }
    return (Get-Item -LiteralPath $java).FullName
}

function Test-NroTaskMatches($Task) {
    $actions = @($Task.Actions)
    return $actions.Count -eq 1 -and
        ([string] $actions[0].WorkingDirectory).TrimEnd([char[]] '\/') -eq $server.TrimEnd([char[]] '\/') -and
        $actions[0].Arguments -eq $arguments -and
        [System.IO.Path]::GetFileName([string] $actions[0].Execute) -ieq 'java.exe'
}

function Test-NroTaskPersistent($Task) {
    $bootTrigger = $Task.Triggers | Where-Object {
        $_.Enabled -and $_.CimClass.CimClassName -eq 'MSFT_TaskBootTrigger'
    } | Select-Object -First 1
    return [bool] $bootTrigger -and [string] $Task.Principal.LogonType -in @('Password', '1') -and
        $Task.Settings.ExecutionTimeLimit -eq 'PT0S' -and $Task.State -ne 'Disabled'
}

try {
    foreach ($required in @('NroPower\nro-power.jar','nro-hso\config.properties','nro-web-ops\web-ops.properties')) {
        if (-not (Test-Path -LiteralPath (Join-Path $server $required) -PathType Leaf)) {
            throw "Thieu $required. Chep hai tep cai dat vao thu muc server\NroPower cua game dang dung."
        }
    }

    $controlConfig = Join-Path $PSScriptRoot 'nro-power.properties'
    if (-not (Test-Path -LiteralPath $controlConfig -PathType Leaf)) {
        throw 'Chua co nro-power.properties. Chay run-nro-power.cmd --init va dien tep .power.php theo huong dan.'
    }
    $settingsText = Get-Content -LiteralPath $controlConfig -Raw
    $portText = Read-NroProperty $settingsText 'control.port'
    if ($null -eq $portText) { $portText = '17617' }
    $controlPort = 0
    if ($portText -notmatch '^[0-9]{1,5}$' -or -not [int]::TryParse($portText, [ref] $controlPort) -or
        $controlPort -lt 1 -or $controlPort -gt 65535) { throw 'control.port trong nro-power.properties khong hop le.' }
    $controlKey = Read-NroProperty $settingsText 'control.key'
    if ($controlKey -cnotmatch '^[a-f0-9]{64}$') { throw 'control.key can dung 64 ky tu hex thuong.' }

    if (-not $WebConfig) { $WebConfig = $env:NRO_WWW_CONFIG }
    if (-not $WebConfig) { $WebConfig = 'C:\xampp\nro-www-config.php' }
    Write-Host "Thu muc server: $server"
    Test-NroWebSettings $WebConfig $controlPort $controlKey

    $task = Get-ScheduledTask -TaskName $TaskName -TaskPath $taskFolder -ErrorAction SilentlyContinue
    if ($task) { Write-Host "Tac vu $TaskName - $($task.State)" } else { Write-Host "Chua thay tac vu $TaskName" }
    $probe = Read-NroStatus $controlPort $controlKey
    Show-NroStatus $probe $controlPort
    if ($Check) {
        if (-not $probe.Data) {
            if ($task) {
                $info = Get-ScheduledTaskInfo -TaskName $TaskName -TaskPath $taskFolder -ErrorAction SilentlyContinue
                if ($info) { Write-Host "LastTaskResult: $($info.LastTaskResult)" }
            }
            exit 2
        }
        exit 0
    }

    if ($task -and -not (Test-NroTaskMatches $task)) {
        throw "Tac vu $TaskName tro toi lenh hoac thu muc khac. Kiem tra Actions trong Task Scheduler."
    }
    if ($probe.Data) {
        if ($task -and $task.State -eq 'Running' -and (Test-NroTaskPersistent $task)) {
            Write-Host '[OK] NroPower dang chay nen. Quay lai Admin NRO.'
            exit 0
        }
        throw 'NroPower dang chay. Doi game da tat, dung ban NroPower dang mo, roi chay cai dat lai.'
    }
    $listener = Get-NetTCPConnection -LocalPort $controlPort -State Listen -ErrorAction SilentlyContinue |
        Where-Object { $_.LocalAddress -in @('127.0.0.1', '0.0.0.0', '::', '::ffff:127.0.0.1') } |
        Select-Object -First 1
    if ($listener) {
        throw "Cong $controlPort dang co PID $($listener.OwningProcess) nhung chua xac nhan duoc NroPower. Doi chieu tien trinh va khoa."
    }
    if ($task -and $task.State -in @('Running', 'Queued')) {
        throw 'Tac vu dang chay hoac dang doi. Kiem tra Last Run Result va log\nro-power.log truoc khi chay lai.'
    }

    foreach ($required in @('target\rongthanonline-0.0.1-SNAPSHOT.jar','resources\json\SkillPaint.json','nro-live-shops.jar','nro-hso\nro-hso.jar','nro-web-ops\nro-web-ops.jar')) {
        if (-not (Test-Path -LiteralPath (Join-Path $server $required) -PathType Leaf)) {
            throw "Thieu $required. Doi chieu bo game da cai truoc khi bat game tu web."
        }
    }
    if (-not $task -or -not (Test-NroTaskPersistent $task)) {
        $java = Get-NroJava
        $windowsUser = $env:USERNAME
        if ($env:USERDOMAIN -and $windowsUser) { $windowsUser = "$env:USERDOMAIN\$windowsUser" }
        $message = 'Nhap mat khau tai khoan Windows chay game de tac vu chay duoc khi dang xuat.'
        if ($windowsUser) {
            $credential = Get-Credential -UserName $windowsUser -Message $message
        } else {
            $credential = Get-Credential -Message $message
        }
        if (-not $credential) { throw 'Da huy nhap thong tin tai khoan Windows.' }
        $action = New-ScheduledTaskAction -Execute $java -Argument $arguments -WorkingDirectory $server
        $trigger = New-ScheduledTaskTrigger -AtStartup
        $options = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit ([TimeSpan]::Zero) `
            -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
            -RestartCount 3 -RestartInterval ([TimeSpan]::FromMinutes(1))
        Register-ScheduledTask -TaskName $TaskName -TaskPath $taskFolder -Action $action -Trigger $trigger `
            -Settings $options -User $credential.UserName -Password ($credential.GetNetworkCredential().Password) `
            -RunLevel Limited -Description 'NRO SPARKS game controller' -Force | Out-Null
        Write-Host "[OK] Da cai tac vu $TaskName de khoi dong cung Windows."
    }

    Start-ScheduledTask -TaskName $TaskName -TaskPath $taskFolder
    $deadline = [DateTime]::UtcNow.AddSeconds(20)
    do {
        Start-Sleep -Seconds 1
        $probe = Read-NroStatus $controlPort $controlKey
    } until ($probe.Data -or [DateTime]::UtcNow -ge $deadline)
    Show-NroStatus $probe $controlPort
    if (-not $probe.Data) {
        $info = Get-ScheduledTaskInfo -TaskName $TaskName -TaskPath $taskFolder
        throw "Tac vu chua mo duoc NroPower. LastTaskResult=$($info.LastTaskResult). Xem log\nro-power.log; xem cua so run-nro-power.cmd neu can."
    }
    Write-Host '[OK] Mo lai Admin NRO > Tong quan > May chu SPARKS.'
    exit 0
} catch {
    Write-Host "LOI: $($_.Exception.Message)" -ForegroundColor Red
    exit 1
}
