<?php
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Content-Type: application/json');
header('Cache-Control: no-store');
$user=currentUser();
if($_SERVER['REQUEST_METHOD']!=='POST'||($user['role']??'')!=='client'||!validCsrf()){
    http_response_code(403);exit('null');
}
$id=positiveInt(input($_POST,'item'));
$save=input($_POST,'save');
if(!$id||!in_array($save,['0','1'],true)){
    http_response_code(400);exit('null');
}
$uid=(int)$user['user_id'];
try {
    $params=['uid'=>$uid,'id'=>$id];
    if($save==='1'){
        try {
            query('INSERT INTO obi_favorite(client_id,item_id) VALUES(:uid,:id)',$params);
        } catch(PDOException $e){
            if((int)($e->errorInfo[1]??0)!==1062) throw $e;
        }
    } else {
        query('DELETE FROM obi_favorite WHERE client_id=:uid AND item_id=:id',$params);
    }
    echo json_encode(array_map('intval',query('SELECT item_id FROM obi_favorite WHERE client_id=:uid',['uid'=>$uid])->fetchAll(PDO::FETCH_COLUMN)));
} catch(PDOException $e){
    error_log('Favorites SQLSTATE '.$e->getCode());
    http_response_code(500);echo 'null';
}
