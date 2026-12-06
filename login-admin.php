<?php
// Seamlessly forward to the dual-state sliding login interface in admin mode
header("Location: login.php?mode=admin");
exit;
