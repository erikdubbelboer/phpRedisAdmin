<?php

// Submits the edit form the way a browser does, against a live Redis, and checks that the TTL survives.
// Redis is REDIS_HOST:REDIS_PORT (default 127.0.0.1:16379); skipped when unreachable.

require_once dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$host = getenv('REDIS_HOST') ?: '127.0.0.1';
$port = intval(getenv('REDIS_PORT') ?: '16379', 10);
$web  = '127.0.0.1:' . (getenv('WEB_PORT') ?: '18090');

if (!($fp = @fsockopen($host, $port, $errno, $errstr, 1))) {
  fwrite(STDERR, "SKIP live Redis $host:$port unreachable\n");
  exit(0);
}
fclose($fp);

$redis  = new Predis\Client("tcp://$host:$port");
$key    = 'phpra-test:ttl';
$failed = 0;

// [name, command that creates the key, edit.php parameters, changed form fields, command that reads the key, expected].
$cases = array(
  array('string', array('SET', $key, 'old'), 'type=string',
    array('value' => 'new'), array('GET', $key), 'new'),
  array('hash value', array('HSET', $key, 'field', 'old'), 'type=hash&hkey=field',
    array('value' => 'new'), array('HGETALL', $key), array('field', 'new')),
  array('hash field name', array('HSET', $key, 'field', 'old'), 'type=hash&hkey=field',
    array('hkey' => 'name'), array('HGETALL', $key), array('name', 'old')),
  array('list', array('RPUSH', $key, 'old'), 'type=list&index=0',
    array('value' => 'new'), array('LRANGE', $key, '0', '-1'), array('new')),
  array('set', array('SADD', $key, 'old'), 'type=set&value=old',
    array('value' => 'new'), array('SMEMBERS', $key), array('new')),
  array('zset value', array('ZADD', $key, '1', 'old'), 'type=zset&score=1&value=old',
    array('value' => 'new'), array('ZRANGE', $key, '0', '-1', 'WITHSCORES'), array('new', '1')),
  array('zset score', array('ZADD', $key, '1', 'old'), 'type=zset&score=1&value=old',
    array('score' => '2'), array('ZRANGE', $key, '0', '-1', 'WITHSCORES'), array('old', '2')),
);

// A copy of the app, so the real config.inc.php is left alone.
$app = sys_get_temp_dir() . '/phpra-test-' . getmypid();
mkdir("$app/includes", 0700, true);
foreach (array_merge(glob("$root/includes/*.php"), array("$root/edit.php")) as $file) {
  copy($file, $app . substr($file, strlen($root)));
}
symlink("$root/vendor", "$app/vendor");
$config = array(
  'servers' => array(array('host' => $host, 'port' => $port)),
  'seperator' => ':', 'keys' => false, 'allow_no_auth' => true, 'maxkeylen' => 100,
);
file_put_contents("$app/includes/config.inc.php", '<?php $config = ' . var_export($config, true) . ';');

$server = proc_open(array(PHP_BINARY, '-S', $web, '-t', $app),
  array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
for ($try = 0; $try < 50 && !($fp = @fsockopen('tcp://' . $web)); ++$try) {
  usleep(100000);
}

foreach ($cases as $case) {
  list($name, $create, $params, $changes, $read, $expected) = $case;

  foreach (array(-1, 1000) as $ttl) {
    $redis->del($key);
    $redis->executeRaw($create);
    if ($ttl > 0) {
      $redis->expire($key, $ttl);
    }

    $url  = "http://$web/edit.php?s=0&d=0&key=" . urlencode($key) . '&' . $params;
    $fp   = fopen($url, 'r');
    $page = stream_get_contents($fp);
    $meta = stream_get_meta_data($fp);
    preg_match('/^Set-Cookie: ([^;]+)/mi', implode("\n", $meta['wrapper_data']), $cookie);

    // Send back every field of the form together with the changes.
    preg_match('/<option value="(\w+)"\s+selected/', $page, $type);
    preg_match('/<textarea [^>]*>(.*?)<\/textarea>/s', $page, $value);
    preg_match_all('/<input type="(?:hidden|text)" name="([^"]*)"[^>]*? value="([^"]*)"/', $page, $inputs, PREG_SET_ORDER);
    $post = array('type' => $type[1], 'value' => html_entity_decode($value[1], ENT_QUOTES, 'utf-8'));
    foreach ($inputs as $input) {
      $post[$input[1]] = html_entity_decode($input[2], ENT_QUOTES, 'utf-8');
    }
    file_get_contents($url, false, stream_context_create(array('http' => array(
      'method'  => 'POST',
      'header'  => "Content-Type: application/x-www-form-urlencoded\r\nCookie: $cookie[1]",
      'content' => http_build_query(array_merge($post, $changes)),
    ))));

    $result = $redis->executeRaw($read);
    $left   = $redis->ttl($key);
    if ($result !== $expected || ($ttl > 0 ? $left < $ttl - 60 || $left > $ttl : $left != -1)) {
      ++$failed;
      fwrite(STDERR, "FAIL $name: TTL $ttl became $left, value " . json_encode($result) . "\n");
    }
  }
}

proc_terminate($server);
proc_close($server);
$redis->del($key);
unlink("$app/vendor");
array_map('unlink', array_merge(glob("$app/includes/*"), array("$app/edit.php")));
rmdir("$app/includes");
rmdir($app);

if ($failed) {
  exit(1);
}

echo "OK\n";
