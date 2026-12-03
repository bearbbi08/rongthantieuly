[CmdletBinding()]
param(
    [ValidateSet('FixHso', 'CopyNro', 'Both', 'CopyHsoWeb', 'CopyNroWeb', 'CheckCoin', 'ConfigureConnections', 'CheckConnections')]
    [string]$Action = 'Both',

    [string]$XamppRoot = 'C:\xampp',
    [string]$GameRoot = 'C:\Games\RONGTHANONLINE-FULL',
    [string]$HsoPackageRoot,
    [string]$HsoWebRoot,
    [string]$HsoBasePath = '/hso',
    [string]$NroWebRoot,
    [string]$NroBasePath = '/nro',
    [string]$NroConfigPath,
    [string]$HsoAuthUrl,
    [string]$HsoGameCode,
    [switch]$SetHsoKey,

    [ValidateRange(1, 65535)]
    [int]$ApachePort = 80
)

$ErrorActionPreference = 'Stop'
$Prefix = $PSScriptRoot
$XamppRoot = (Resolve-Path -LiteralPath $XamppRoot).Path
if (-not (Test-Path -LiteralPath (Join-Path $XamppRoot 'php\php.exe') -PathType Leaf)) {
    throw "Khong tim thay PHP XAMPP tai $XamppRoot\php\php.exe. Chinh -XamppRoot."
}
if (-not $HsoWebRoot) {
    $HsoWebRoot = Join-Path $XamppRoot 'htdocs\hso'
}
if (-not $NroWebRoot) {
    $NroWebRoot = Join-Path $XamppRoot 'htdocs\nro'
}
if (-not $HsoPackageRoot) {
    $HsoPackageRoot = Join-Path (Split-Path -Parent $Prefix) 'HSONTC_WWW_XAMPP_Admin'
}
foreach ($basePath in @($HsoBasePath, $NroBasePath)) {
    if ($basePath -notmatch '^(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*/?$') {
        throw 'BasePath vi du /hso, /nro hoac chuoi rong cho web root.'
    }
}
$RunId = (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0, 8)
$BackupRoot = Join-Path (Join-Path $XamppRoot 'nro-install-backups') $RunId
$HsoUrl = 'http://127.0.0.1:{0}{1}/api/game-auth.php' -f $ApachePort, $HsoBasePath.TrimEnd('/')
$WalletUrl = 'http://127.0.0.1:{0}{1}/api/game-wallet.php' -f $ApachePort, $HsoBasePath.TrimEnd('/')
$NroAdminUrl = 'http://127.0.0.1:{0}{1}/admin/?tab=coin' -f $ApachePort, $NroBasePath.TrimEnd('/')
if (-not $NroConfigPath) {
    $NroConfigPath = $env:NRO_WWW_CONFIG
    if (-not $NroConfigPath) { $NroConfigPath = Join-Path $XamppRoot 'nro-www-config.php' }
}


function Install-NroFile([string]$SourceFile, [string]$TargetFile, [string]$BackupName) {
    if (-not (Test-Path -LiteralPath $SourceFile -PathType Leaf)) {
        throw "Thieu trong goi cai dat: $SourceFile"
    }
    if ((Test-Path -LiteralPath $TargetFile) -and -not (Test-Path -LiteralPath $TargetFile -PathType Leaf)) {
        throw "Duong dan tep dang la thu muc: $TargetFile"
    }
    if (Test-Path -LiteralPath $TargetFile -PathType Leaf) {
        $sourceSum = (Get-FileHash -LiteralPath $SourceFile -Algorithm SHA256).Hash
        $targetSum = (Get-FileHash -LiteralPath $TargetFile -Algorithm SHA256).Hash
        if ($sourceSum -eq $targetSum) { return }
        $backup = Join-Path $BackupRoot $BackupName
        [void][IO.Directory]::CreateDirectory((Split-Path -Parent $backup))
        Copy-Item -LiteralPath $TargetFile -Destination $backup -Force
    }
    [void][IO.Directory]::CreateDirectory((Split-Path -Parent $TargetFile))
    Copy-Item -LiteralPath $SourceFile -Destination $TargetFile -Force
}

function Install-SiteFolder([string]$SourceFolder, [string]$TargetFolder, [string]$BackupName, [string[]]$Skip = @()) {
    $folder = (Get-Item -LiteralPath $SourceFolder).FullName
    Get-ChildItem -LiteralPath $folder -Recurse -Force -File | ForEach-Object {
        $relative = $_.FullName.Substring($folder.Length + 1)
        if ($relative -notin $Skip) {
            Install-NroFile $_.FullName (Join-Path $TargetFolder $relative) (Join-Path $BackupName $relative)
        }
    }
}

function Get-ApacheRules([string]$Path) {
    if (-not (Test-Path -LiteralPath $Path -PathType Leaf)) { return '' }
    $lines = Get-Content -LiteralPath $Path | Where-Object {
        $_.Trim() -and -not $_.TrimStart().StartsWith('#')
    }
    return (($lines -join ' ').Trim() -replace '\s+', ' ')
}

function Test-HsoUrl {
    if (-not (Get-Command curl.exe -ErrorAction SilentlyContinue)) {
        Write-Warning "Hay mo $HsoUrl. Phan hoi dung khi GET la HTTP 405 va JSON error=method."
        return $false
    }
    Write-Host "Kiem tra $HsoUrl"
    $response = & curl.exe --noproxy '*' --max-time 8 -sS -i $HsoUrl
    $exitCode = $LASTEXITCODE
    $response | ForEach-Object { Write-Host $_ }
    $joined = $response -join [Environment]::NewLine
    return ($exitCode -eq 0 -and $joined -match '(?m)^HTTP/\S+\s+405\b' -and $joined -match '"error"\s*:\s*"method"')
}

function Repair-Hso {
    $api = Join-Path $HsoWebRoot 'api'
    $entry = Join-Path $api 'game-auth.php'
    if (-not (Test-Path -LiteralPath $entry -PathType Leaf)) {
        throw "Khong tim thay $entry. Kiem tra thu muc website HSO va muc Loi 404 trong ../../README.md."
    }
    $source = Join-Path $Prefix 'HSO_FIX\api\.htaccess'
    $target = Join-Path $api '.htaccess'
    if (Test-Path -LiteralPath $target -PathType Leaf) {
        $currentRules = Get-ApacheRules $target
        $plannedRules = Get-ApacheRules $source
        $legacyRules = 'Require all denied <Files "game-auth.php"> AuthMerging Off Require all granted </Files>'
        if ($currentRules -notin @('', 'Require all denied', $legacyRules, $plannedRules)) {
            if (Test-HsoUrl) {
                Write-Host 'HSO da tra 405 JSON. Cau hinh tuy chinh da tuong thich.'
                return
            }
            throw "Tep $target co quy tac rieng. Xem muc Quy tac Apache tuy chinh trong ../../README.md."
        }
    }
    Install-NroFile $source $target 'HSO\api\.htaccess'
    Write-Host "Da cap nhat $target"
    if (Test-HsoUrl) {
        Write-Host 'HSO API da hoat dong. GET 405 voi JSON error=method la dung.'
    } else {
        Write-Warning 'Chua xac nhan duoc API. Xem ket qua curl va bang loi Apache trong ../../README.md.'
    }
}

function Copy-HsoWeb {
    $source = Join-Path $HsoPackageRoot 'WWW'
    foreach ($name in @('index.php', '.htaccess', 'api\.htaccess', 'api\game-wallet.php', 'app\request_transport.php')) {
        if (-not (Test-Path -LiteralPath (Join-Path $source $name) -PathType Leaf)) {
            throw "Thieu $source\$name. Giai nen goi HSO moi va dung -HsoPackageRoot tro vao thu muc co WWW."
        }
    }
    if (-not (Test-Path -LiteralPath (Join-Path $HsoWebRoot 'config.php') -PathType Leaf)) {
        throw "Khong tim thay $HsoWebRoot\config.php. Dung -HsoWebRoot tro vao website HSO dang chay."
    }
    $skip = @('config.php')
    foreach ($name in @('.htaccess', 'api\.htaccess')) {
        $sourceRules = Get-ApacheRules (Join-Path $source $name)
        $targetRules = Get-ApacheRules (Join-Path $HsoWebRoot $name)
        $previousRules = if ($name -eq '.htaccess') {
            $sourceRules -replace '<IfModule setenvif_module>.*?</IfModule> ', ''
        } else {
            'Require all denied <Files "game-auth.php"> AuthMerging Off Require all granted </Files>'
        }
        $knownRules = @('', $sourceRules, $previousRules)
        if ($name -eq 'api\.htaccess') { $knownRules += 'Require all denied' }
        if ($targetRules -notin $knownRules) {
            $skip += $name
            Write-Warning "Giu quy tac Apache rieng trong $HsoWebRoot\$name. Xem muc Apache tuy chinh trong ../../README.md."
        }
    }
    Install-SiteFolder $source $HsoWebRoot 'WWW-HSO' $skip
    Write-Host "Web HSO: $HsoWebRoot. Giu cau hinh $HsoWebRoot\config.php."
}

function Copy-NroWeb {
    $source = Join-Path $Prefix 'WWW'
    $currentRules = Get-ApacheRules (Join-Path $NroWebRoot '.htaccess')
    $sourceRules = Get-ApacheRules (Join-Path $source '.htaccess')
    $skip = @()
    if ($currentRules -notin @('', 'Options -Indexes DirectoryIndex index.php', $sourceRules)) {
        $skip += '.htaccess'
        Write-Warning "Giu quy tac Apache rieng trong $NroWebRoot\.htaccess. Xem muc Apache tuy chinh trong ../../README.md."
    }
    Install-SiteFolder $source $NroWebRoot 'WWW-NRO' $skip
    $webConfig = $NroConfigPath
    if (-not (Test-Path -LiteralPath $webConfig)) {
        Install-NroFile (Join-Path $Prefix 'Config\nro-www-config.example.php') $webConfig 'nro-www-config.php'
    }
    Write-Host "Web NRO: $NroWebRoot"
    Write-Host "Cau hinh web: $webConfig"
}

function Copy-Nro {
    $server = Join-Path $GameRoot 'server'
    $required = @(
        'pom.xml',
        'target\rongthanonline-0.0.1-SNAPSHOT.jar',
        'resources\json\SkillPaint.json'
    )
    foreach ($rel in $required) {
        if (-not (Test-Path -LiteralPath (Join-Path $server $rel) -PathType Leaf)) {
            throw "Thieu $server\$rel. Giai nen RONGTHANONLINE-FULL.zip hoac truyen -GameRoot dung tang."
        }
    }
    Copy-NroWeb
    Install-SiteFolder (Join-Path $Prefix 'GameLogin') $server 'Server-NRO'
    Install-SiteFolder (Join-Path $Prefix 'GameBridge\nro-web-ops') (Join-Path $server 'nro-web-ops') 'Server-NRO\nro-web-ops'
    foreach ($launcher in @('run.bat', 'run-nro-www.cmd', 'run-nro-www.sh')) {
        Install-NroFile (Join-Path $Prefix "GameBridge\$launcher") (Join-Path $server $launcher) "Server-NRO\$launcher"
    }

    $gameConfig = Join-Path $server 'nro-hso\config.properties'
    $bridgeConfig = Join-Path $server 'nro-web-ops\web-ops.properties'
    if (-not (Test-Path -LiteralPath $gameConfig)) {
        Install-NroFile (Join-Path $server 'nro-hso\config.properties.example') $gameConfig 'Server-NRO\nro-hso\config.properties'
    }
    if (-not (Test-Path -LiteralPath $bridgeConfig)) {
        Install-NroFile (Join-Path $server 'nro-web-ops\web-ops.properties.example') $bridgeConfig 'Server-NRO\nro-web-ops\web-ops.properties'
    }
    Write-Host "Server NRO: $server"
    Write-Host "Cau hinh game: $gameConfig"
    Write-Host "Cau hinh van hanh: $bridgeConfig"
    Write-Host 'Xem muc sua ket noi HSO va Java trong ../../README.md neu thieu khoa.'
}

function Test-CoinEndpoint([string]$Url, [int]$ExpectedStatus, [string]$Marker = '') {
    $response = & curl.exe --noproxy '*' --max-time 8 -sS -i $Url
    $exitCode = $LASTEXITCODE
    $statusLine = $response | Where-Object { $_ -match '^HTTP/\S+ \d{3}\b' } | Select-Object -Last 1
    $body = $response -join [Environment]::NewLine
    $statusOk = $exitCode -eq 0 -and $statusLine -match "^HTTP/\S+ $ExpectedStatus\b"
    $methodOk = $ExpectedStatus -ne 405 -or $body -match '"error"\s*:\s*"method"'
    $markerOk = -not $Marker -or $body -match ("(?im)^X-Sparks-Coin-Web:\s*" + [regex]::Escape($Marker) + "\s*$")
    $ok = $statusOk -and $methodOk -and $markerOk
    if ($ok) {
        Write-Host "[OK] $Url ($ExpectedStatus)"
    } else {
        Write-Warning "$Url tra ve [$statusLine], mong doi $ExpectedStatus va dau nhan ban cai $Marker neu co."
    }
    return $ok
}

function Test-CoinSetup {
    if (-not (Get-Command curl.exe -ErrorAction SilentlyContinue)) {
        throw 'Khong co curl.exe. Xem cac lenh kiem tra HTTP trong ../../README.md.'
    }
    $authOk = Test-CoinEndpoint $HsoUrl 405
    $walletOk = Test-CoinEndpoint $WalletUrl 405 'hso-2'
    $nroOk = Test-CoinEndpoint $NroAdminUrl 200 'nro-2'
    if (-not ($authOk -and $walletOk -and $nroOk)) {
        throw 'Kiem tra Apache, duong dan va phien ban tep theo bang trang thai trong ../../README.md.'
    }
    Write-Host 'Da kiem tra duong dan PHP. Tiep tuc kiem tra khoa HSO, SQL va giao dich thu theo huong dan.'
}

function Invoke-NroConnections([bool]$Configure) {
    $php = Join-Path $XamppRoot 'php\php.exe'
    $tool = Join-Path $NroWebRoot 'tools\connections.php'
    if (-not (Test-Path -LiteralPath $tool -PathType Leaf)) {
        throw "Thieu $tool. Chay -Action CopyNro hoac CopyNroWeb truoc."
    }
    if (-not (Test-Path -LiteralPath $NroConfigPath -PathType Leaf)) {
        throw "Khong tim thay cau hinh $NroConfigPath. Chinh -NroConfigPath theo Admin NRO."
    }
    $phpArgs = @($tool, "--config=$NroConfigPath")
    if ($Configure) {
        $serverFolder = Join-Path $GameRoot 'server'
        $webParent = Join-Path $XamppRoot 'htdocs'
        $phpArgs += @('--apply', "--server=$serverFolder", "--document-root=$webParent",
            "--backup-dir=$BackupRoot", "--default-hso-url=$HsoUrl")
        if ($HsoAuthUrl) { $phpArgs += "--hso-url=$HsoAuthUrl" }
        if ($HsoGameCode) { $phpArgs += "--hso-code=$HsoGameCode" }
    }
    if ($Configure -and $SetHsoKey) {
        $secureKey = Read-Host 'Dan khoa HSO cua ma nro-web (hoac ma da chi dinh)' -AsSecureString
        $privatePtr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureKey)
        try {
            $textKey = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($privatePtr)
            $textKey | & $php @phpArgs '--hso-key-stdin'
        } finally {
            [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($privatePtr)
            Remove-Variable textKey -ErrorAction SilentlyContinue
            $secureKey.Dispose()
        }
    } else {
        & $php @phpArgs
    }
    if ($LASTEXITCODE -ne 0) {
        throw 'Kiem tra thong bao HSO va Java phia tren.'
    }
}

try {
    if ($Action -in @('FixHso', 'Both')) { Repair-Hso }
    if ($Action -in @('CopyNro', 'Both')) { Copy-Nro }
    if ($Action -eq 'CopyNroWeb') { Copy-NroWeb }
    if ($Action -eq 'CopyHsoWeb') { Copy-HsoWeb }
    if ($Action -eq 'CheckCoin') { Test-CoinSetup }
    if ($Action -eq 'ConfigureConnections') { Invoke-NroConnections $true }
    if ($Action -eq 'CheckConnections') { Invoke-NroConnections $false }
} finally {
    if (Test-Path -LiteralPath $BackupRoot -PathType Container) {
        Write-Host "Ban sao cac tep da thay: $BackupRoot"
    }
}
