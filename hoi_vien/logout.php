<?php
require_once dirname(__DIR__) . '/bootstrap.php';

logoutMember();
setFlash('info', 'Bạn đã đăng xuất khỏi Cổng Hội viên.');
redirect('hoi_vien/login.php');