[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidatePattern('^\d{1,3}(\.\d{1,3}){3}$')]
    [string]$LanIp,
    [string]$XamppPath = 'C:\xampp',
    [ValidateRange(1024, 65535)]
    [int]$HttpPort = 8080,
    [ValidateRange(1024, 65535)]
    [int]$HttpsPort = 8443
)

$ErrorActionPreference = 'Stop'

if ($HttpPort -eq $HttpsPort) {
    throw 'The local HTTP and HTTPS ports must be different.'
}

$parsedIp = $null
if (-not [System.Net.IPAddress]::TryParse($LanIp, [ref]$parsedIp) -or
    $parsedIp.AddressFamily -ne [System.Net.Sockets.AddressFamily]::InterNetwork) {
    throw "Enter the computer's IPv4 address, for example 192.168.1.25."
}

$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
$principal = New-Object Security.Principal.WindowsPrincipal($identity)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Run PowerShell as Administrator so the script can configure XAMPP Apache and the private-network firewall.'
}

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$xamppRoot = [System.IO.Path]::GetFullPath($XamppPath)
$openssl = Join-Path $xamppRoot 'apache\bin\openssl.exe'
$httpd = Join-Path $xamppRoot 'apache\bin\httpd.exe'
$httpdConf = Join-Path $xamppRoot 'apache\conf\httpd.conf'
$vhostConf = Join-Path $xamppRoot 'apache\conf\extra\httpd-foodloop-local-https.conf'

foreach ($requiredPath in @($openssl, $httpd, $httpdConf)) {
    if (-not (Test-Path -LiteralPath $requiredPath -PathType Leaf)) {
        throw "Required XAMPP file not found: $requiredPath. Pass the correct -XamppPath."
    }
}

$apacheConfig = [System.IO.File]::ReadAllText($httpdConf)
if ($apacheConfig -notmatch '(?m)^\s*LoadModule\s+ssl_module\s+') {
    throw "XAMPP Apache SSL is not enabled. Enable LoadModule ssl_module in $httpdConf, then run this script again."
}

$localHttps = Join-Path $projectRoot 'local-https'
$publicDirectory = Join-Path $projectRoot 'public'
$caKey = Join-Path $localHttps 'foodloop-local-ca.key'
$caCertificate = Join-Path $localHttps 'foodloop-local-ca.crt'
$serverKey = Join-Path $localHttps 'foodloop-server.key'
$serverCsr = Join-Path $localHttps 'foodloop-server.csr'
$serverCertificate = Join-Path $localHttps 'foodloop-server.crt'
$caDownload = Join-Path $publicDirectory 'foodloop-local-ca.cer'
$iosProfile = Join-Path $publicDirectory 'foodloop-local-ca.mobileconfig'

if (-not (Test-Path -LiteralPath $publicDirectory -PathType Container)) {
    throw "Project public folder not found: $publicDirectory. Run this from the FoodLoop project."
}

New-Item -ItemType Directory -Path $localHttps -Force | Out-Null
$utf8NoBom = New-Object -TypeName System.Text.UTF8Encoding -ArgumentList $false

if ((Test-Path -LiteralPath $caKey) -xor (Test-Path -LiteralPath $caCertificate)) {
    throw "The local CA key and certificate are incomplete in $localHttps. Restore both files or remove that local folder and rerun the setup."
}

if (-not (Test-Path -LiteralPath $caKey)) {
    $caConfigPath = Join-Path $localHttps 'ca-openssl.cnf'
    $caConfig = @'
[req]
distinguished_name = distinguished_name
x509_extensions = v3_ca
prompt = no

[distinguished_name]
CN = FoodLoop Local Development CA

[v3_ca]
basicConstraints = critical,CA:TRUE
keyUsage = critical,keyCertSign,cRLSign
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid:always
'@
    [System.IO.File]::WriteAllText($caConfigPath, $caConfig, $utf8NoBom)
    & $openssl req -x509 -newkey rsa:3072 -nodes -sha256 -days 3650 -keyout $caKey -out $caCertificate -config $caConfigPath
    if ($LASTEXITCODE -ne 0) {
        throw 'Could not create the local certificate authority.'
    }
}

$serverConfigPath = Join-Path $localHttps 'server-openssl.cnf'
$serverConfig = @"
[req]
distinguished_name = distinguished_name
prompt = no

[distinguished_name]
CN = $LanIp

[server_certificate]
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = @alternate_names
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid,issuer

[alternate_names]
IP.1 = $LanIp
IP.2 = 127.0.0.1
DNS.1 = localhost
"@
[System.IO.File]::WriteAllText($serverConfigPath, $serverConfig, $utf8NoBom)

foreach ($oldServerFile in @($serverKey, $serverCsr, $serverCertificate)) {
    if (Test-Path -LiteralPath $oldServerFile) {
        Remove-Item -LiteralPath $oldServerFile -Force
    }
}

& $openssl req -new -newkey rsa:2048 -nodes -sha256 -keyout $serverKey -out $serverCsr -config $serverConfigPath
if ($LASTEXITCODE -ne 0) {
    throw 'Could not create the HTTPS server certificate request.'
}

& $openssl x509 -req -in $serverCsr -CA $caCertificate -CAkey $caKey -CAcreateserial -out $serverCertificate -days 825 -sha256 -extfile $serverConfigPath -extensions server_certificate
if ($LASTEXITCODE -ne 0) {
    throw 'Could not sign the HTTPS server certificate with the local CA.'
}

$verificationOutput = & $openssl verify -CAfile $caCertificate -verify_ip $LanIp $serverCertificate 2>&1
if ($LASTEXITCODE -ne 0) {
    throw "The generated server certificate did not validate for $LanIp. $verificationOutput"
}

& $openssl x509 -in $caCertificate -outform DER -out $caDownload
if ($LASTEXITCODE -ne 0) {
    throw 'Could not write the Android CA certificate download.'
}

$certificateBase64 = [Convert]::ToBase64String([System.IO.File]::ReadAllBytes($caDownload))
$profileUuid = [guid]::NewGuid().ToString().ToUpperInvariant()
$payloadUuid = [guid]::NewGuid().ToString().ToUpperInvariant()
$profile = @"
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>PayloadContent</key>
    <array>
        <dict>
            <key>PayloadCertificateFileName</key>
            <string>FoodLoopLocalCA.cer</string>
            <key>PayloadContent</key>
            <data>$certificateBase64</data>
            <key>PayloadDisplayName</key>
            <string>FoodLoop Local Development CA</string>
            <key>PayloadIdentifier</key>
            <string>local.foodloop.ca.certificate</string>
            <key>PayloadType</key>
            <string>com.apple.security.root</string>
            <key>PayloadUUID</key>
            <string>$payloadUuid</string>
            <key>PayloadVersion</key>
            <integer>1</integer>
        </dict>
    </array>
    <key>PayloadDisplayName</key>
    <string>FoodLoop Local HTTPS Test</string>
    <key>PayloadIdentifier</key>
    <string>local.foodloop.https</string>
    <key>PayloadOrganization</key>
    <string>FoodLoop Local Development</string>
    <key>PayloadRemovalDisallowed</key>
    <false/>
    <key>PayloadType</key>
    <string>Configuration</string>
    <key>PayloadUUID</key>
    <string>$profileUuid</string>
    <key>PayloadVersion</key>
    <integer>1</integer>
</dict>
</plist>
"@
[System.IO.File]::WriteAllText($iosProfile, $profile, $utf8NoBom)

$projectPublic = ($publicDirectory -replace '\\', '/')
$localHttpsConfig = ($localHttps -replace '\\', '/')
$vhostTemplate = @"
Listen $HttpPort
Listen $HttpsPort

<VirtualHost *:$HttpPort>
    ServerName $LanIp
    DocumentRoot "$projectPublic"
    <Directory "$projectPublic">
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>

<VirtualHost *:$HttpsPort>
    ServerName $LanIp
    DocumentRoot "$projectPublic"
    SSLEngine on
    SSLCertificateFile "$localHttpsConfig/foodloop-server.crt"
    SSLCertificateKeyFile "$localHttpsConfig/foodloop-server.key"
    <Directory "$projectPublic">
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
"@

$includeLine = 'Include conf/extra/httpd-foodloop-local-https.conf'
$includePattern = '(?m)^\s*Include\s+conf/extra/httpd-foodloop-local-https\.conf\s*$'
$originalHttpdConfig = [System.IO.File]::ReadAllText($httpdConf)
$previousVhostConfig = $null
if (Test-Path -LiteralPath $vhostConf) {
    $previousVhostConfig = [System.IO.File]::ReadAllText($vhostConf)
}

$timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
Copy-Item -LiteralPath $httpdConf -Destination "$httpdConf.foodloop-$timestamp.bak"
if ($null -ne $previousVhostConfig) {
    Copy-Item -LiteralPath $vhostConf -Destination "$vhostConf.foodloop-$timestamp.bak"
}
[System.IO.File]::WriteAllText($vhostConf, $vhostTemplate, $utf8NoBom)

if ($originalHttpdConfig -notmatch $includePattern) {
    $updatedHttpdConfig = $originalHttpdConfig.TrimEnd() + "`r`n`r`n# FoodLoop local HTTPS`r`n$includeLine`r`n"
    [System.IO.File]::WriteAllText($httpdConf, $updatedHttpdConfig, $utf8NoBom)
}

Push-Location (Join-Path $xamppRoot 'apache')
try {
    & $httpd -t
    $configExitCode = $LASTEXITCODE
}
finally {
    Pop-Location
}

if ($configExitCode -ne 0) {
    [System.IO.File]::WriteAllText($httpdConf, $originalHttpdConfig, $utf8NoBom)
    if ($null -eq $previousVhostConfig) {
        Remove-Item -LiteralPath $vhostConf -Force -ErrorAction SilentlyContinue
    } else {
        [System.IO.File]::WriteAllText($vhostConf, $previousVhostConfig, $utf8NoBom)
    }
    throw 'Apache rejected the local HTTPS configuration. The previous Apache config was restored; check the error above.'
}

foreach ($port in @($HttpPort, $HttpsPort)) {
    $ruleName = "FoodLoop Local Web $port"
    if (-not (Get-NetFirewallRule -DisplayName $ruleName -ErrorAction SilentlyContinue)) {
        New-NetFirewallRule -DisplayName $ruleName -Direction Inbound -Action Allow -Protocol TCP -LocalPort $port -Profile Private -RemoteAddress LocalSubnet | Out-Null
    }
}

Write-Host ''
Write-Host 'FoodLoop local HTTPS is configured. Restart Apache in XAMPP Control Panel.'
Write-Host "Android CA download: http://${LanIp}:$HttpPort/foodloop-local-ca.cer"
Write-Host "FoodLoop HTTPS:      https://${LanIp}:$HttpsPort/"
Write-Host 'Keep local-https private. Never send or upload its .key files.'
