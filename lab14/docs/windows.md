# Локальный запуск на Windows

Команды выполняются из папки `lab14/src`. Если службы уже работают, повторно запускать их не нужно.

На подготовленном компьютере для запуска остановленных служб используются следующие команды PowerShell.

```powershell
$pg = "$env:LOCALAPPDATA\ISIT\lab9-pg"
$rt = "$env:LOCALAPPDATA\ISIT\lab10"
& "C:\Program Files\PostgreSQL\18\bin\pg_ctl.exe" -D "$pg\data" -l "$pg\server.log" -o "-p 55439 -h 127.0.0.1" start
Start-Process "$rt\redis\redis-server.exe" -WorkingDirectory "$rt\redis" -ArgumentList '--bind 127.0.0.1 --port 6380 --save "" --appendonly no' -WindowStyle Hidden
```

Владелец базы `library14` использует учебную запись `lab9` с паролем `secret`. Если база ещё не создана, необходимо выполнить команду.

```powershell
& "C:\Program Files\PostgreSQL\18\bin\createdb.exe" -h 127.0.0.1 -p 55439 -U postgres -O lab9 library14
```

[Архив OpenSearch для Windows](https://artifacts.opensearch.org/releases/bundle/opensearch/2.17.1/opensearch-2.17.1-windows-x64.zip) распакован в `%LOCALAPPDATA%\ISIT\lab13`. Используется встроенная Java. В файле `opensearch-2.17.1\config\opensearch.yml` заданы следующие параметры. Доступ без пароля разрешён только на локальном компьютере.

```yaml
cluster.name: isit13
network.host: 127.0.0.1
http.port: 9213
transport.port: 9313
discovery.type: single-node
plugins.security.disabled: true
```

OpenSearch запускается в отдельном терминале. Перед подготовкой базы нужно дождаться ответа по адресу [http://127.0.0.1:9213/](http://127.0.0.1:9213/).

```powershell
$os = "$env:LOCALAPPDATA\ISIT\lab13\opensearch-2.17.1"
$env:OPENSEARCH_JAVA_OPTS = '-Xms512m -Xmx512m'
& "$os\bin\opensearch.bat"
```

Для ClickHouse 25.8 используется локальная виртуальная машина QEMU с ускорением WHPX. Grafana 11.3.0 с плагином ClickHouse 4.23.5 запускается в Windows. Скрипт рассчитан на готовое окружение в `%LOCALAPPDATA%\ISIT\lab14`. Для установки на другом компьютере предусмотрен [Docker Compose](../src/docker-compose.yml).

```powershell
.\start-analytics.ps1
```

После запуска ClickHouse по адресу [http://127.0.0.1:8124/ping](http://127.0.0.1:8124/ping) появляется ответ `Ok.`. Доступность Grafana можно проверить по адресу [http://127.0.0.1:3014/api/health](http://127.0.0.1:3014/api/health). Далее выполняются команды из [инструкции запуска](../README.md).
