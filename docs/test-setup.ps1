# Offline smoke test for Windows PowerShell. No secrets, Discord calls or live files.
$ErrorActionPreference='Stop'
$temp=Join-Path ([IO.Path]::GetTempPath()) ('score-test-'+[guid]::NewGuid())
$private=Join-Path $temp 'wordlebot'
New-Item -ItemType Directory -Path $private | Out-Null
$scriptPath=Join-Path $temp 'setup.ps1'
Copy-Item -LiteralPath "$PSScriptRoot\..\setup.ps1" -Destination $scriptPath
New-Item -ItemType File -Path "$private\cron.php" | Out-Null
$answers=[Collections.Queue]::new()
function Read-Host($Prompt,[switch]$AsSecureString){
    if($AsSecureString){return ConvertTo-SecureString ('x'*40) -AsPlainText -Force}
    return $answers.Dequeue()
}
function Invoke-RestMethod($Uri,$Headers,$MaximumRedirection,$TimeoutSec){
    if($Uri -ne 'https://discord.com/api/v10/applications/@me'){throw 'Unexpected URL'}
    return @{name='Demo';id='444444444444444444';verify_key=('b'*64)}
}
try{
    $answers.Enqueue('invalid')
    $answers.Enqueue('https://discord.com/channels/111111111111111111/222222222222222222/333333333333333333')
    $answers.Enqueue('1454')
    & $scriptPath
    $config=Get-Content -LiteralPath "$private\config.php" -Raw
    $start=(Get-Content -LiteralPath "$private\seed.json" -Raw|ConvertFrom-Json).start
    if($start.number -ne 1454 -or $start.source -ne '333333333333333333'){throw 'Seed mismatch'}
    foreach($match in @("'names'=>[]","'live'=>false","'server'=>'111111111111111111'","'channel'=>'222222222222222222'","'app'=>'444444444444444444'")){
        if(!$config.Contains($match)){throw "Missing $match"}
    }
    $answers.Enqueue('')
    & $scriptPath
    if((Get-Content -LiteralPath "$private\config.php" -Raw) -cne $config){throw 'Unexpected change'}
    $answers.Enqueue('LIVE')
    & $scriptPath
    if(!(Get-Content -LiteralPath "$private\config.php" -Raw).Contains("'live'=>true")){throw 'Activation failed'}
    & $scriptPath
    Write-Host 'Windows wizard checks passed.'
}finally{
    foreach($name in 'config.php','seed.json','cron.php'){Remove-Item -LiteralPath (Join-Path $private $name) -ErrorAction SilentlyContinue}
    Remove-Item -LiteralPath $scriptPath
    Remove-Item -LiteralPath $private
    Remove-Item -LiteralPath $temp
}
