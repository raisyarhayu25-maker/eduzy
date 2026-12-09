<?php
// EDUZY API (PHP + MySQL untuk XAMPP). Ubah kredensial di bawah jika perlu.
const DB_HOST='127.0.0.1', DB_USER='root', DB_PASS='', DB_NAME='eduzy';
session_start(); header('Content-Type: application/json; charset=utf-8');
function out($d,$c=200){http_response_code($c);echo json_encode($d);exit;}
function err($m,$c=400){out(['error'=>$m],$c);}
try{
  $pdo=new PDO('mysql:host='.DB_HOST.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}catch(Exception $e){err('Koneksi MySQL gagal. Pastikan MySQL di XAMPP sudah Start.',500);}
$pdo->exec('CREATE DATABASE IF NOT EXISTS '.DB_NAME.' CHARACTER SET utf8mb4'); $pdo->exec('USE '.DB_NAME);
function q($s,$a=[],$one=false){global $pdo;$st=$pdo->prepare($s);$st->execute($a);$r=$st->fetchAll();return $one?($r[0]??null):$r;}
function ex($s,$a=[]){global $pdo;$pdo->prepare($s)->execute($a);return $pdo->lastInsertId();}
$nowS=fn()=>date('Y-m-d\TH:i'); $day=fn($d)=>date('Y-m-d\T23:59',strtotime("$d days"));
// --- skema + seed
$pdo->exec("CREATE TABLE IF NOT EXISTS users(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120),username VARCHAR(80) UNIQUE,pw VARCHAR(255),role VARCHAR(10),kelas VARCHAR(40),nip VARCHAR(40),subject VARCHAR(80),active TINYINT DEFAULT 1,must_change TINYINT DEFAULT 0,created VARCHAR(20))");
$pdo->exec("CREATE TABLE IF NOT EXISTS tasks(id INT AUTO_INCREMENT PRIMARY KEY,title VARCHAR(200),subject VARCHAR(80),teacher_id INT,deadline VARCHAR(20),formats VARCHAR(80),max_mb INT DEFAULT 20,instruction TEXT,created VARCHAR(20))");
$pdo->exec("CREATE TABLE IF NOT EXISTS subs(id INT AUTO_INCREMENT PRIMARY KEY,task_id INT,student_id INT,file VARCHAR(255),url VARCHAR(500),submitted VARCHAR(20),score INT NULL,comment TEXT,followup VARCHAR(10),graded_at VARCHAR(20),UNIQUE(task_id,student_id))");
if(q('SELECT COUNT(*) n FROM users',[],true)['n']==0){
  $U=fn(...$a)=>ex('INSERT INTO users(name,username,pw,role,kelas,nip,subject,created) VALUES(?,?,?,?,?,?,?,?)',$a); $h=fn($p)=>password_hash($p,PASSWORD_DEFAULT);
  $U('Administrator','admin',$h('admin123'),'admin',null,null,null,$day(-120));
  $U('Pak Putut Aji Nalendro','Putut Aji Nalendro',$h('guru123'),'guru',null,'G-001','Pemrograman Web',$day(-100));
  foreach([['Sulistiah','Sulistiah'],['Raisya Putri Rahayu','Raisya Putri'],['Azhimi Almi','Azhimi Almi']] as $s)$U($s[0],$s[1],$h('siswa123'),'siswa','XI RPL 1',null,null,$day(-30));
  $T=fn(...$a)=>ex('INSERT INTO tasks(title,subject,teacher_id,deadline,formats,instruction,created) VALUES(?,?,?,?,?,?,?)',$a);
  $T('Membuat Website Portofolio','Pemrograman Web',2,$day(14),'.pdf, .zip, .docx','Buat website portofolio pribadi dengan minimal 3 halaman. Kumpulkan berkas proyek atau tautan repositori.',$day(-20));
  $T('Laporan Praktik Jaringan','Jaringan Komputer',2,$day(-3),'.pdf, .docx','Susun laporan praktik jaringan lengkap dengan hasil pengujian koneksi.',$day(-25));
  $T('Desain Poster Digital','Desain Grafis',2,$day(21),'.png, .jpg','Rancang poster digital bertema sekolah.',$day(-18));
  $T('Kuis Basis Data','Basis Data',2,$day(-10),'.pdf','Kerjakan kuis ERD dan unggah jawabannya.',$day(-30));
  $S=fn(...$a)=>ex('INSERT INTO subs(task_id,student_id,file,submitted,score,comment,followup,graded_at) VALUES(?,?,?,?,?,?,?,?)',$a);
  $S(4,3,'kuis-basis-data-sulistiah.pdf',$day(-12),88,'Rapi. ERD sudah tepat.','selesai',$day(-11));
  $S(2,3,'laporan-jaringan-sulistiah.pdf',$day(-4),72,'Tambahkan hasil pengujian koneksi dan kesimpulan pada laporan.','revisi',$day(-3));
  $S(1,5,'portofolio-azhimi.zip',$day(1),null,null,null,null); $S(2,4,'laporan-raisya.pdf',$day(-4),null,null,null,null);
}
// --- helper
function me(){return empty($_SESSION['uid'])?null:q('SELECT * FROM users WHERE id=? AND active=1',[$_SESSION['uid']],true);}
function need(...$roles){$u=me(); if(!$u)err('Belum masuk.',401); if($roles&&!in_array($u['role'],$roles))err('Dilarang.',403); return $u;}
function pub($u){unset($u['pw']);return $u;}
function newpw(){return bin2hex(random_bytes(4));}
function taskList($u){$o=[];$now=date('Y-m-d\TH:i');
  foreach(q('SELECT t.*,us.name teacher FROM tasks t JOIN users us ON us.id=t.teacher_id ORDER BY t.created DESC,t.id DESC') as $t){
    if($u['role']=='guru'&&$t['teacher_id']!=$u['id'])continue;
    $s=$u['role']=='siswa'?q('SELECT * FROM subs WHERE task_id=? AND student_id=?',[$t['id'],$u['id']],true):null; $t['sub']=$s;
    $t['status']=$s?($s['score']===null?'Sudah Dikumpulkan':($s['followup']=='revisi'?'Perlu diperbaiki':'Dinilai')):($t['deadline']<$now?'Terlambat':'Belum Dikumpulkan');
    $o[]=$t;} return $o;}
$J=json_decode(file_get_contents('php://input'),true)?:[]; $M=$_SERVER['REQUEST_METHOD']; $r=$_GET['r']??'/';
$m=fn($re)=>preg_match('#^'.$re.'$#',$r,$GLOBALS['mm']);

// --- route
if($r=='/login'&&$M=='POST'){
  $u=q('SELECT * FROM users WHERE LOWER(username)=LOWER(?)',[$J['username']??''],true);
  if(!$u||!password_verify($J['password']??'',$u['pw']))err('Username atau password salah.');
  if(!$u['active'])err('Akun nonaktif. Hubungi Admin sekolah.',403);
  $_SESSION['uid']=$u['id']; out(pub($u));}
if($r=='/logout'){session_destroy();out(['ok'=>1]);}
if($r=='/me')out(($u=me())?pub($u):null);
if($r=='/password'&&$M=='POST'){$u=need();ex('UPDATE users SET pw=?,must_change=0 WHERE id=?',[password_hash($J['password'],PASSWORD_DEFAULT),$u['id']]);out(['ok'=>1]);}
if($r=='/stats'){$u=need();
  if($u['role']=='admin'){$c=fn($x)=>(int)q('SELECT COUNT(*) n FROM users WHERE role=?',[$x],true)['n'];
    out(['total'=>$c('admin')+$c('guru')+$c('siswa'),'guru'=>$c('guru'),'siswa'=>$c('siswa'),'admin'=>$c('admin'),'recent'=>q('SELECT name,role,created FROM users ORDER BY created DESC,id DESC LIMIT 3')]);}
  if($u['role']=='guru'){$s=q('SELECT s.score FROM subs s JOIN tasks t ON t.id=s.task_id WHERE t.teacher_id=?',[$u['id']]);
    out(['tasks'=>(int)q('SELECT COUNT(*) n FROM tasks WHERE teacher_id=?',[$u['id']],true)['n'],'masuk'=>count($s),'belum'=>count(array_filter($s,fn($x)=>$x['score']===null)),'sudah'=>count(array_filter($s,fn($x)=>$x['score']!==null))]);}
  $t=taskList($u);$late=fn($x)=>in_array($x['status'],['Belum Dikumpulkan','Terlambat']);
  out(['belum'=>count(array_filter($t,$late)),'sudah'=>count(array_filter($t,fn($x)=>!$late($x))),'telat'=>count(array_filter($t,fn($x)=>$x['status']=='Terlambat')),'latest'=>array_slice($t,0,3)]);}
// akun (admin)
if($r=='/users'&&$M=='GET'){need('admin');$s='%'.($_GET['q']??'').'%';out(array_map('pub',q('SELECT * FROM users WHERE name LIKE ? OR username LIKE ? ORDER BY created,id',[$s,$s])));}
if($r=='/users'&&$M=='POST'){need('admin');
  if(empty($J['name'])||empty($J['username']))err('Nama dan username wajib diisi.');
  if(q('SELECT 1 x FROM users WHERE LOWER(username)=LOWER(?)',[$J['username']]))err('Username sudah digunakan.');
  $pw=newpw();$id=ex('INSERT INTO users(name,username,pw,role,kelas,nip,subject,must_change,created) VALUES(?,?,?,?,?,?,?,1,?)',[$J['name'],$J['username'],password_hash($pw,PASSWORD_DEFAULT),$J['role'],$J['kelas']??null,$J['nip']??null,$J['subject']??null,$nowS()]);
  out(['id'=>$id,'password'=>$pw]);}
if($r=='/users/import'&&$M=='POST'){need('admin');$f=fopen($_FILES['file']['tmp_name'],'r');$h=fgetcsv($f);$h[0]=preg_replace('/^\xEF\xBB\xBF/','',$h[0]);$rows=[];$ok=true;
  while(($l=fgetcsv($f))!==false){if(count($l)<count($h))continue;$d=array_combine($h,array_slice($l,0,count($h)));$dup=(bool)q('SELECT 1 x FROM users WHERE LOWER(username)=LOWER(?)',[$d['username']??'']);$rows[]=['name'=>$d['nama']??'','kelas'=>$d['kelas']??'','username'=>$d['username']??'','valid'=>!$dup];$ok=$ok&&!$dup;}
  if($ok&&!empty($_GET['commit']))foreach($rows as $x)ex('INSERT INTO users(name,username,pw,role,kelas,must_change,created) VALUES(?,?,?,?,?,1,?)',[$x['name'],$x['username'],password_hash('siswa123',PASSWORD_DEFAULT),'siswa',$x['kelas'],$nowS()]);
  out(['rows'=>$rows,'ok'=>$ok]);}
if($m('/users/(\d+)/reset')&&$M=='POST'){need('admin');$pw=newpw();ex('UPDATE users SET pw=?,must_change=1 WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$mm[1]]);out(['password'=>$pw]);}
if($m('/users/(\d+)')){need('admin');$i=$mm[1];
  if($M=='PUT')ex('UPDATE users SET name=?,username=?,kelas=?,active=? WHERE id=?',[$J['name'],$J['username'],$J['kelas']??null,(int)($J['active']??1),$i]);
  out(pub(q('SELECT * FROM users WHERE id=?',[$i],true)));}
// tugas
if($r=='/tasks'&&$M=='GET'){out(taskList(need('guru','siswa')));}
if($r=='/tasks'&&$M=='POST'){$u=need('guru');if(empty($J['title'])||empty($J['deadline']))err('Judul dan deadline wajib diisi.');
  out(['id'=>ex('INSERT INTO tasks(title,subject,teacher_id,deadline,formats,instruction,created) VALUES(?,?,?,?,?,?,?)',[$J['title'],$u['subject'],$u['id'],$J['deadline'].'T23:59',$J['formats']?:'.pdf',$J['instruction']??'',$nowS()])]);}
if($m('/tasks/(\d+)/submit')&&$M=='POST'){$u=need('siswa');$i=$mm[1];$url=$_POST['url']??'';
  $old=q('SELECT * FROM subs WHERE task_id=? AND student_id=?',[$i,$u['id']],true);if($old&&$old['followup']!='revisi')err('Tugas sudah dikumpulkan.');
  $name=null;
  if(!empty($_FILES['file']['name'])){$t=q('SELECT formats FROM tasks WHERE id=?',[$i],true);$fn=$_FILES['file']['name'];$okf=false;
    foreach(explode(',',$t['formats']) as $e)if(str_ends_with(strtolower($fn),trim($e)))$okf=true;
    if(!$okf)err('Format berkas tidak sesuai: '.$t['formats']);
    $name=bin2hex(random_bytes(3)).'-'.preg_replace('/[^A-Za-z0-9._-]/','_',$fn);
    if(!move_uploaded_file($_FILES['file']['tmp_name'],__DIR__.'/uploads/'.$name))err('Gagal menyimpan berkas (maks 20 MB).');
  }elseif(!$url)err('Pilih berkas atau isi URL.');
  ex('DELETE FROM subs WHERE task_id=? AND student_id=?',[$i,$u['id']]);
  ex('INSERT INTO subs(task_id,student_id,file,url,submitted) VALUES(?,?,?,?,?)',[$i,$u['id'],$name,$url?:null,$nowS()]);out(['ok'=>1]);}
if($r=='/subs'&&$M=='GET'){$u=need('guru','siswa');$w=$u['role']=='guru'?'t.teacher_id=?':'s.student_id=?';
  out(q("SELECT s.*,t.title,t.subject,us.name student,us.kelas,tc.name teacher FROM subs s JOIN tasks t ON t.id=s.task_id JOIN users us ON us.id=s.student_id JOIN users tc ON tc.id=t.teacher_id WHERE $w ORDER BY s.submitted DESC,s.id DESC",[$u['id']]));}
if($m('/subs/(\d+)/grade')&&$M=='PUT'){need('guru');$sc=$J['score']??'';if(!is_numeric($sc)||$sc<0||$sc>100)err('Nilai harus 0–100.');
  ex('UPDATE subs SET score=?,comment=?,followup=?,graded_at=? WHERE id=?',[(int)$sc,$J['comment']??'',$J['followup']??'selesai',$nowS(),$mm[1]]);out(['ok'=>1]);}
err('Endpoint tidak ditemukan.',404);
