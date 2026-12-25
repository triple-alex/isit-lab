# Для подготовленного окружения Windows. Запуск из lab14/src.
$ErrorActionPreference = 'Stop'
$rt14 = "$env:LOCALAPPDATA/ISIT/lab14"
if (!(Test-Path "$rt14/events.raw")) { throw 'Use docker compose up -d for a new installation.' }
function Test-LocalServicePort([int]$Port) {
    $tcp = [Net.Sockets.TcpClient]::new()
    try { $tcp.Connect('127.0.0.1', $Port); return $true }
    catch { return $false }
    finally { $tcp.Dispose() }
}
if (!(Test-LocalServicePort 8124)) {
    if (Get-Process -Name 'qemu-system-x86_64' -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq "$rt14/qemu/qemu-system-x86_64.exe".Replace('/','\') }) {
        throw 'ClickHouse VM already running. Check guest.log.'
    }
    $q=Start-Process "$rt14/qemu/qemu-system-x86_64.exe" -WorkingDirectory $rt14 -WindowStyle Hidden -ArgumentList '-L qemu/share -machine q35 -accel whpx -cpu host -m 4096 -smp 4 -display none -no-reboot -monitor none -serial file:guest.log -kernel kernel -initrd boot.img -append "console=ttyS0 rdinit=/start quiet panic=1" -drive file=events.raw,format=raw,if=virtio -nic user,model=virtio-net-pci,restrict=on,hostfwd=tcp:127.0.0.1:8124-:8123' -RedirectStandardError "$rt14/qerr.txt" -RedirectStandardOutput "$rt14/qout.txt" -PassThru
    $q.Id|Set-Content "$rt14/q.pid"
}
if (!(Test-LocalServicePort 3014)) {
    New-Item -ItemType Directory -Force "$rt14/provisioning" | Out-Null
    Copy-Item "$PSScriptRoot/grafana/provisioning/*" "$rt14/provisioning" -Recurse -Force
    $ds="$rt14/provisioning/datasources/clickhouse.yml"
    (Get-Content $ds -Raw).Replace('host: clickhouse','host: 127.0.0.1').Replace('port: 8123','port: 8124')|Set-Content $ds -Encoding utf8
    $dash="$rt14/provisioning/dashboards/dashboards.yml"
    (Get-Content $dash -Raw).Replace('/var/lib/grafana/dashboards',"$PSScriptRoot/grafana/dashboards".Replace('\','/'))|Set-Content $dash -Encoding utf8

    $gf="$rt14/grafana-v11.3.0"
    $env:GF_SERVER_HTTP_ADDR="127.0.0.1";$env:GF_SERVER_HTTP_PORT="3014"
    $env:GF_PATHS_PLUGINS="$rt14/plugins";$env:GF_PATHS_PROVISIONING="$rt14/provisioning"
    $env:GF_USERS_DEFAULT_THEME='light';$env:GF_AUTH_ANONYMOUS_ENABLED='true';$env:GF_AUTH_ANONYMOUS_ORG_ROLE='Viewer'
    $env:GF_ANALYTICS_REPORTING_ENABLED='false';$env:GF_ANALYTICS_CHECK_FOR_UPDATES='false'
    $g=Start-Process "$gf/bin/grafana.exe" -WorkingDirectory $gf -WindowStyle Hidden -ArgumentList 'server' -RedirectStandardOutput "$rt14/grafana.log" -RedirectStandardError "$rt14/grafana-error.log" -PassThru
    $g.Id|Set-Content "$rt14/grafana.pid"

}
