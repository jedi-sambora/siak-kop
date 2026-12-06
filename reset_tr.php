<?php
// Compatibility URL for XAMPP when the project is under htdocs.
header('Cache-Control: no-store');
header('Location: public/reset_tr.php', true, 303);
exit;
