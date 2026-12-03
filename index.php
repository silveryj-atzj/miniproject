<?php
require_once __DIR__ . '/pages/_base.php';

$_title = 'Main Page';

// 在这里用 PDO 查询此页面需要的数据。
// 示例：$stmt = $_db->prepare('SELECT ... FROM ... WHERE ...');
// $stmt->execute([...]);
// $items = $stmt->fetchAll();

require __DIR__ . '/pages/_header.php';
?>

<section>
    <h1>欢迎来到我的网站</h1>
    <p>这里放首页内容。</p>
</section>

<?php require __DIR__ . '/pages/_footer.php'; ?>