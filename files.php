<?php
session_start(); if(empty($_SESSION['uid'])){http_response_code(401);exit;}
$f=__DIR__.'/uploads/'.basename($_GET['f']??''); if(!is_file($f)){http_response_code(404);exit;}
header('Content-Disposition: inline; filename="'.basename($f).'"'); readfile($f);
