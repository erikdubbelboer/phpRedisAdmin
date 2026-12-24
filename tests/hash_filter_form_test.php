<?php

// Submits the hash field filter form the way a browser does, against a live Redis.
// Redis is REDIS_HOST:REDIS_PORT (default 127.0.0.1:16379); skipped when unreachable.

require_once dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$host = getenv('REDIS_HOST') ?: '127.0.0.1';
$port = intval(getenv('REDIS_PORT') ?: '16379', 10);
$web  = '127.0.0.1:' . (getenv('WEB_PORT') ?: '18089');

if (!($fp = @fsockopen($host, $port, $errno, $errstr, 1))) {
  fwrite(STDERR, "SKIP live Redis $host:$port unreachable\n");
  exit(0);
}
fclose($fp);

$redis  = new Predis\Client("tcp://$host:$port");
$failed = 0;

// [server charset, key, field to find, other field], written here in UTF-8.
$cases = array(
  array('cp1251', 'phpra-test:ключ', 'имя', 'город'),
  array(false, 'phpra-test:ключ', 'имя', 'город'),
  array(false, "phpra-test:\xff\"<b>", '"><i>', 'other'),
);

foreach ($cases as $i => $case) {
  list($charset, $key, $field, $other) = $case;
  $stored = function ($str) use ($charset) {
    return $charset ? mb_convert_encoding($str, $charset, 'utf-8') : $str;
  };

  // A copy of the app, so the real config.inc.php is left alone.
  $app = sys_get_temp_dir() . '/phpra-test-' . getmypid() . "-$i";
  mkdir("$app/includes", 0700, true);
  foreach (array_merge(glob("$root/includes/*.php"), array("$root/view.php")) as $file) {
    copy($file, $app . substr($file, strlen($root)));
  }
  symlink("$root/vendor", "$app/vendor");
  $config = array(
    'servers' => array(array('host' => $host, 'port' => $port, 'charset' => $charset)),
    'seperator' => ':', 'keys' => false, 'allow_no_auth' => true, 'maxkeylen' => 100,
  );
  file_put_contents("$app/includes/config.inc.php", '<?php $config = ' . var_export($config, true) . ';');

  $redis->del($stored($key));
  $redis->hset($stored($key), $stored($field), 'wanted-value');
  $redis->hset($stored($key), $stored($other), 'other-value');

  $server = proc_open(array(PHP_BINARY, '-S', $web, '-t', $app),
    array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
  for ($try = 0; $try < 50 && !($fp = @fsockopen('tcp://' . $web)); ++$try) {
    usleep(100000);
  }

  $page = file_get_contents("http://$web/view.php?s=0&d=0&key=" . urlencode($stored($key)));

  // Send back the form's hidden inputs plus the typed (UTF-8) search text.
  preg_match('/<form action="view\.php" method="get">.*?<\/form>/s', $page, $form);
  preg_match_all('/<input type="hidden" name="([^"]*)" value="([^"]*)">/', $form[0], $inputs, PREG_SET_ORDER);
  $query = array();
  foreach ($inputs as $input) {
    $query[$input[1]] = html_entity_decode($input[2], ENT_QUOTES, 'utf-8');
  }
  $query['field'] = $field;
  $result = file_get_contents("http://$web/view.php?" . http_build_query($query));

  $echoed = 'name="field" size="30" value="' . htmlentities($field, ENT_QUOTES, 'utf-8') . '"';
  if (strpos($result, 'wanted-value') === false || strpos($result, 'other-value') !== false
      || strpos($result, $echoed) === false || strpos($result, '<i>') !== false || strpos($result, '<b>') !== false) {
    ++$failed;
    fwrite(STDERR, "FAIL case $i charset=" . var_export($charset, true) . "\n"
      . trim(preg_replace('/\s*\n\s*/', "\n", strip_tags(substr($result, (int)strpos($result, '<body>')), '<input>'))) . "\n");
  }

  proc_terminate($server);
  proc_close($server);
  $redis->del($stored($key));
  unlink("$app/vendor");
  array_map('unlink', array_merge(glob("$app/includes/*"), array("$app/view.php")));
  rmdir("$app/includes");
  rmdir($app);
}

if ($failed) {
  exit(1);
}

echo "OK\n";
