$ErrorActionPreference='Stop'
$path=Join-Path $PSScriptRoot 'config.php'
if(!(Test-Path (Join-Path $PSScriptRoot 'seed.json'))){throw 'Run setup beside seed.json in your private wordlebot folder.'}
if(Test-Path $path){throw 'config.php already exists. Edit it directly to avoid overwriting your settings.'}
function Get-ScoreSetting($prompt,$pattern){
    do{$entry=(Read-Host $prompt).Trim()}until($entry -match $pattern)
    return $entry
}
$site=Join-Path $PSScriptRoot 'channel.json'
if(Test-Path $site){$settings=Get-Content -Raw -Encoding UTF8 $site|ConvertFrom-Json}
else{
    $settings=@{server=(Get-ScoreSetting 'Server ID' '^\d{17,20}$');channel=(Get-ScoreSetting 'Wordle channel ID' '^\d{17,20}$');names=@((Read-Host 'First player name'),(Read-Host 'Second player name'))}
}
if($settings.server -notmatch '^\d{17,20}$' -or $settings.channel -notmatch '^\d{17,20}$'){throw 'Check channel settings.'}
Write-Host 'Use your NEW Discord application only. The token is hidden when pasted.'
$app=Get-ScoreSetting 'Wordle Scorekeeper Application ID' '^\d{17,20}$'
$key=Get-ScoreSetting 'Public Key' '^[a-f0-9]{64}$'
$secret=Read-Host 'New bot token (paste once, then press Enter)' -AsSecureString
$token=[Net.NetworkCredential]::new('',$secret).Password.Trim()
if($token -notmatch '^[a-zA-Z0-9._-]{30,}$'){throw 'Token format not recognized. Try again.'}
$a=$settings.names[0].Replace('\','\\').Replace("'","\'")
$b=$settings.names[1].Replace('\','\\').Replace("'","\'")
$body=@"
<?php
return [
    'live'=>false,
    'server'=>'$($settings.server)',
    'channel'=>'$($settings.channel)',
    'names'=>['$a','$b'],
    'app'=>'$app',
    'public_key'=>'$key',
    'token'=>'$token'
];
"@
[IO.File]::WriteAllText($path,$body,[Text.UTF8Encoding]::new($false))
Write-Host 'Private config.php created in setup mode. Upload it only beside seed.json outside public_html.'