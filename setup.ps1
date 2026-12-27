$ErrorActionPreference='Stop'
$folder=$PSScriptRoot
if(Test-Path -LiteralPath (Join-Path $folder 'wordlebot\cron.php')){$folder=Join-Path $folder 'wordlebot'}
if($folder -match '(^|[\\/])public_html([\\/]|$)'){throw 'Run setup in a private folder outside public_html.'}
$path=Join-Path $folder 'config.php'
$seed=Join-Path $folder 'seed.json'
$utf8=[Text.UTF8Encoding]::new($false)
function Get-ScoreSetting($prompt,$pattern){
    while($true){
        $entry=(Read-Host $prompt).Trim()
        if($entry -match $pattern){return $entry}
        Write-Host 'That format does not look right. Please try again.'
    }
}
Write-Host 'Wordle Scorekeeper | Windows setup'
Write-Host "Private folder: $folder"
if(Test-Path -LiteralPath $path){
    $current=[IO.File]::ReadAllText($path)
    if(!$current.Contains('// Scorekeeper wizard') -or !$current.Contains("'live'=>false,")){
        Write-Host 'Existing configuration left unchanged.'
        return
    }
    Write-Host 'Only continue if the host printed Setup only with correct totals and Discord accepted your endpoint.'
    if((Read-Host 'Type LIVE to enable automatic posting, or press Enter to cancel') -ceq 'LIVE'){
        $next=$current.Replace("'live'=>false,","'live'=>true,")
        [IO.File]::WriteAllText($path,$next,$utf8)
        Write-Host 'Upload only the updated config.php to the PRIVATE wordlebot folder. Keep state.json.'
    }
    return
}
$newSeed=!(Test-Path -LiteralPath $seed)
$names=''
if($newSeed){
    Write-Host 'Right-click the latest official daily results recap with at least two players. Choose Copy Message Link.'
    $link=Get-ScoreSetting 'Paste the recap link' '^https://(?:(?:ptb|canary|www)\.)?discord(?:app)?\.com/channels/\d{17,20}/\d{17,20}/\d{17,20}/?(?:\?.*)?$'
    $ids=([uri]$link).AbsolutePath.Trim('/').Split('/')
    $server=$ids[1];$channel=$ids[2];$message=$ids[3]
    $number=Get-ScoreSetting 'Puzzle number from the recap image (digits only, not the group streak)' '^[1-9]\d{0,4}$'
    $seedText=@{start=@{number=[int]$number;source=$message}}|ConvertTo-Json -Depth 3
}else{
    Write-Host 'Keeping existing seed.json.'
    $site=Join-Path $folder 'channel.json'
    if(Test-Path -LiteralPath $site){
        $settings=Get-Content -LiteralPath $site -Raw -Encoding UTF8|ConvertFrom-Json
        $server=$settings.server;$channel=$settings.channel
    }else{
        $server=Get-ScoreSetting 'Server ID' '^\d{17,20}$'
        $channel=Get-ScoreSetting 'Wordle channel ID' '^\d{17,20}$'
    }
    if($server -notmatch '^\d{17,20}$' -or $channel -notmatch '^\d{17,20}$'){throw 'Check channel settings.'}
    if(!(Get-Content -LiteralPath $seed -Raw -Encoding UTF8|ConvertFrom-Json).start){
        $labels=$settings.names
        if(!$labels){$labels=@((Read-Host 'First player name'),(Read-Host 'Second player name'))}
        $names=($labels|ForEach-Object {"'"+$_.Replace('\','\\').Replace("'","\'")+"'"}) -join ','
    }
}
Write-Host 'Paste your own Scorekeeper bot token. Input is hidden. Setup checks it directly with discord.com.'
$secret=Read-Host 'Bot token' -AsSecureString
$token=[Net.NetworkCredential]::new('',$secret).Password.Trim()
if($token -notmatch '^[a-zA-Z0-9._-]{30,}$'){throw 'Token format not recognized. Run setup again.'}
try{
    [Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12
    $info=Invoke-RestMethod -Uri 'https://discord.com/api/v10/applications/@me' -Headers @{Authorization="Bot $token"} -MaximumRedirection 0 -TimeoutSec 15
    $app=$info.id;$key=$info.verify_key
    if($app -notmatch '^\d{17,20}$' -or $key -notmatch '^[a-f0-9]{64}$'){throw 'Missing app details'}
    Write-Host "Connected to $($info.name)."
}catch{
    if($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -eq 401){throw 'Discord rejected the token. Check the Bot tab and retry.'}
    Write-Host 'Automatic lookup unavailable. Copy these from General Information in the Discord Developer Portal.'
    $app=Get-ScoreSetting 'Application ID' '^\d{17,20}$'
    $key=Get-ScoreSetting 'Public Key' '^[a-f0-9]{64}$'
}
$body=@"
<?php
// Scorekeeper wizard
return [
    'live'=>false,
    'server'=>'$server',
    'channel'=>'$channel',
    'names'=>[$names],
    'app'=>'$app',
    'public_key'=>'$key',
    'token'=>'$token'
];
"@
if($newSeed){[IO.File]::WriteAllText($seed,$seedText,$utf8)}
[IO.File]::WriteAllText($path,$body,$utf8)
Write-Host 'Ready in setup mode. Keep config.php and seed.json private.'
Write-Host '1. Upload the two folders as shown in the README. Only index.php goes on the public site.'
Write-Host '2. Set the Discord endpoint and schedule private cron.php every minute.'
Write-Host '3. Wait for history to finish importing. Check the totals, then run setup.cmd again to enable posting.'
