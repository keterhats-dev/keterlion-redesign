# Scans live pages as a guest (headless Edge) and lists every visible element painted in brand gold. Read-only.
param([string[]]$paths, [string]$mobile = '', [string]$outFile)
$d = $PSScriptRoot
$check = [IO.File]::ReadAllText((Join-Path $d 'scan.js'), [Text.Encoding]::UTF8)
$ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'; $size = '1400,950'
if ($mobile) { $ua = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36'; $size = '390,844' }
$all = @()
foreach ($p in $paths) {
  $lines = & (Join-Path (Split-Path $d) 'zakeke-svg\cdp-test.ps1') -url ('https://keterlion.com' + $p) -check $check -ua $ua -size $size -mobile $mobile
  $b = $lines | Where-Object { $_ -like 'BEFORE: *' } | Select-Object -First 1
  try { $v = ($b.Substring(8) | ConvertFrom-Json).result.value; $all += $v; "$p : ok" } catch { "$p : FAILED $b" }
}
[IO.File]::WriteAllText($outFile, '[' + ($all -join ',') + ']', (New-Object Text.UTF8Encoding $false))
