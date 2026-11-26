$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$audit=Join-Path $root ('audits/hp-offline-20261102/backup-'+[DateTime]::UtcNow.ToString('yyyyMMddHHmmssfff'))
$bundle=Join-Path $audit 'synthetic-bundle'
[IO.Directory]::CreateDirectory("$bundle/files") | Out-Null
[IO.File]::WriteAllText("$bundle/database.sql",'-- SYNTHETIC ONLY, not a real DB backup')
[IO.File]::WriteAllText("$bundle/files/contract.txt",'SYNTHETIC CONTRACT')
$tool=Join-Path $root 'deploy/windows/Backup-Manifest.ps1'
$manifest=Join-Path $audit 'manifest.json'
& $tool -Mode Create -BundleDirectory $bundle -ManifestPath $manifest
& $tool -Mode Verify -BundleDirectory $bundle -ManifestPath $manifest
$checks=@('create/verify synthetic bundle')
function Must-Fail([scriptblock]$Action) {
    $failed=$false
    try { & $Action | Out-Null } catch { $failed=$true }
    if (-not $failed) { throw 'Expected rejection did not occur.' }
}
Must-Fail { & $tool -Mode Create -BundleDirectory $bundle -ManifestPath $manifest }
$checks+='manifest overwrite rejected'
[IO.File]::WriteAllText("$bundle/files/contract.txt",'CORRUPTION')
Must-Fail { & $tool -Mode Verify -BundleDirectory $bundle -ManifestPath $manifest }
$checks+='corruption detected'
[IO.File]::WriteAllText("$bundle/files/contract.txt",'SYNTHETIC CONTRACT')
Move-Item -LiteralPath "$bundle/database.sql" -Destination "$audit/temporarily-missing.sql"
Must-Fail { & $tool -Mode Verify -BundleDirectory $bundle -ManifestPath $manifest }
$checks+='missing file detected'
Move-Item -LiteralPath "$audit/temporarily-missing.sql" -Destination "$bundle/database.sql"
[IO.File]::WriteAllText("$bundle/extra.txt",'EXTRA')
Must-Fail { & $tool -Mode Verify -BundleDirectory $bundle -ManifestPath $manifest }
$checks+='extra file detected'
Move-Item -LiteralPath "$bundle/extra.txt" -Destination "$audit/extra.txt"
$restored=Join-Path $audit 'restored-synthetic-copy'
Copy-Item -LiteralPath $bundle -Destination $restored -Recurse
& $tool -Mode Verify -BundleDirectory $restored -ManifestPath $manifest
$checks+='copied bundle verifies against original manifest'
$report=@{checks=$checks; result='PASS'; count=$checks.Count; primary_database_accessed=$false; real_restore_performed=$false}
$report | ConvertTo-Json -Depth 5 | Set-Content -LiteralPath "$audit/result.json" -Encoding UTF8
$report | ConvertTo-Json -Depth 5
