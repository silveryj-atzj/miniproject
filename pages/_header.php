<?php
$_title = $_title ?? 'PistonPro';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="/resources/images/logo-favicon.png">
    <title><?= encode($_title) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="/assets/js/app.js"></script>
    <script src="/assets/js/ajax-helpers.js"></script>
    <script src="/assets/js/ajax.js"></script>
</head>
<body>
    <header class="site-header">
        <a href="/index.php">网站名称</a>

        <nav aria-label="主导航">
            <a href="/index.php">首页</a>
        </nav>
    </header>

    <main>