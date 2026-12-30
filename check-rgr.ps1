$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$name = 'obi-check-' + [guid]::NewGuid().ToString('N').Substring(0,10)
function Invoke-ObiCheck {
    docker compose -f docker-compose.yml --env-file .env.example -p $name @args
    if ($LASTEXITCODE -ne 0) { throw "Compose failed ($name)" }
}
$oldPort = $env:WEB_PORT
$env:WEB_PORT = '18086'
try {
    Invoke-ObiCheck up -d --build --wait --wait-timeout 180
    Invoke-ObiCheck exec -T web sh -c 'php -l /var/www/html/*.php /var/www/src/*.php'
    $test = @'
<?php
require '/var/www/src/db.php';
function verify($ok,$check){if(!$ok)throw new Exception($check);echo "OK $check\n";}
require '/var/www/src/helpers.php';
foreach ([1,2,3,4] as $n) verify(hallFits($n,2) && !hallFits($n,3) && !hallFits($n,4),"two seats $n");
foreach (range(5,16) as $n) verify(hallFits($n,4) && !hallFits($n,5),"four seats $n");
verify(!hallFits(0,1) && !hallFits(17,1) && !hallFits(2,0),'invalid table or guests');
require '/var/www/src/orders.php';
require '/var/www/src/permissions.php';
verify(!validCsrf(),'missing CSRF token rejected');
verify(h('<tag>')==='&lt;tag&gt;','HTML escaped');
verify(!canAccess('client','catalog','edit') && !canAccess('waiter','catalog','delete') && canAccess('admin','catalog','create'),'role matrix');
$entities=require '/var/www/src/entities.php';
$uid=(int)query("SELECT MIN(user_id) FROM `user` WHERE role='client'")->fetchColumn();
$food=(int)query('SELECT MIN(food_id) FROM food')->fetchColumn();
verify($uid>0 && $food>0,'seed records');
function counts(){return query('SELECT (SELECT COUNT(*) FROM `order`),(SELECT COUNT(*) FROM order_item),(SELECT COUNT(*) FROM audit_log)')->fetch(PDO::FETCH_NUM);}
$before=counts();
try {
    createOrder(['user_id'=>$uid,'order_status'=>'new'],$food,null,$entities);
    throw new Exception('Expected missing session');
} catch(RuntimeException $error) {
    verify($error->getMessage()==='Authenticated user required.' && !db()->inTransaction() && $before===counts(),'createOrder rollback');
}
verify(query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()==26,'26 tables');
verify(query('SELECT COUNT(*) FROM obi_item')->fetchColumn()==191,'191 items');
foreach(query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $g) echo $g."\n";
try {query('DROP TABLE obi_missing_permission_probe');throw new Exception('Unexpected permission');}
catch(PDOException $e){verify($e->errorInfo[1]===1142,'DROP denied 1142');}
$e=$entities["catalog"];
db()->beginTransaction();
$d=query($e['get'],['id'=>1])->fetch();
unset($d['id']);
$d['title']='CRUD probe';
query($e['insert'],$d);
$id=(int)db()->lastInsertId();
$d['price']='123.45';
query($e['update'],$d+['id'=>$id]);
verify(query($e['get'],['id'=>$id])->fetch()['price']=='123.45','catalog update');
verify(query($e['delete'],['id'=>$id])->rowCount()===1,'catalog delete');
query($e['insert'],$d);
db()->rollBack();
verify(query('SELECT COUNT(*) FROM obi_item')->fetchColumn()==191,'rollback');
'@
    $test | docker compose -f docker-compose.yml --env-file .env.example -p $name exec -T web php
    if ($LASTEXITCODE -ne 0) { throw 'Database check failed' }
    $response = Invoke-WebRequest -UseBasicParsing 'http://127.0.0.1:18086/login.php'
    if ($response.Content -notmatch 'csrf') { throw 'Login form failed' }
    Write-Host 'RGR CHECK OK' -ForegroundColor Green
} finally {
    docker compose -f docker-compose.yml --env-file .env.example -p $name down -v
    $env:WEB_PORT = $oldPort
}
