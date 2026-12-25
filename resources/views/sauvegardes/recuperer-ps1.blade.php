# CITYWORK - recuperation automatique de la derniere sauvegarde sur ce PC.
# A planifier chaque jour (Planificateur de taches Windows). Le jeton est secret :
# gardez ce fichier dans votre dossier personnel.
param(
    [string]$Dossier = (Join-Path $env:USERPROFILE 'Documents\Sauvegardes CITYWORK'),
    [int]$Garder = 30
)
$ErrorActionPreference = 'Stop'
$Url = '{!! $url !!}'
$Jeton = '{!! $jeton !!}'

[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
New-Item -ItemType Directory -Force -Path $Dossier | Out-Null
$journal = Join-Path $Dossier 'journal.txt'
$tmp = Join-Path $Dossier 'telechargement.part'
try {
    $r = Invoke-WebRequest -Uri $Url -Headers @{ Authorization = "Bearer $Jeton" } -OutFile $tmp -PassThru -UseBasicParsing
    $nom = [string]($r.Headers['X-Sauvegarde-Nom'] | Select-Object -First 1)
    $sha = [string]($r.Headers['X-Sauvegarde-Sha256'] | Select-Object -First 1)
    if ($nom -notmatch '^citywork-[0-9-]+\.zip$') { throw "Reponse inattendue du serveur." }
    if ((Get-FileHash $tmp -Algorithm SHA256).Hash.ToLower() -ne $sha.ToLower()) { throw "Empreinte SHA-256 differente : telechargement altere." }
    $cible = Join-Path $Dossier $nom
    if (Test-Path $cible) { Remove-Item $tmp } else { Move-Item $tmp $cible }
    Get-ChildItem $Dossier -Filter 'citywork-*.zip' | Sort-Object Name -Descending | Select-Object -Skip $Garder | Remove-Item
    Add-Content $journal "$(Get-Date -Format 'yyyy-MM-dd HH:mm') OK $nom"
} catch {
    if (Test-Path $tmp) { Remove-Item $tmp }
    Add-Content $journal "$(Get-Date -Format 'yyyy-MM-dd HH:mm') ECHEC $($_.Exception.Message)"
    exit 1
}
