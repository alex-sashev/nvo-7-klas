<?php
// Copy to config.php on the server. This folder must be closed to the web.
return [
  'db_dsn'  => 'mysql:host=127.0.0.1;port=3306;dbname=YOUR_DB;charset=utf8mb4',
  'db_user' => 'YOUR_DB_USER',
  'db_pass' => 'YOUR_DB_PASSWORD',
  // Code a new family types when registering. The admin can change it in the app.
  'invite'  => 'CHANGE-ME',
  // Claude API calls per family per day.
  'daily_ai' => 150,
  'model'   => 'claude-opus-5-5',
];
