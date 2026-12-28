<?php

// Submits the edit form the way a browser does, against a live Redis, and checks the saved value and that the TTL survives.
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
$json   = 'phpra-test:json';
$failed = 0;

// [name, command that creates the key, edit.php parameters, changed form fields, command that reads the key, expected].
// Without parameters the first edit link of view.php is used.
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

  // Line breaks have to stay the way they are.
  array('string with \n', array('SET', $key, "\na\nb\n"), 'type=string',
    array(), array('GET', $key), "\na\nb\n"),
  array('string with \r\n', array('SET', $key, "\r\na\r\nb"), 'type=string',
    array(), array('GET', $key), "\r\na\r\nb"),
  array('hash value with \n', array('HSET', $key, 'field', "a\nb"), 'type=hash&hkey=field',
    array('value' => "a\nc"), array('HGETALL', $key), array('field', "a\nc")),
  array('list with \n', array('RPUSH', $key, "a\nb"), 'type=list&index=0',
    array('value' => "a\nc"), array('LRANGE', $key, '0', '-1'), array("a\nc")),
  array('set with \n', array('SADD', $key, "a\nb"), 'type=set&value=a%0Ab',
    array('value' => "a\nc"), array('SMEMBERS', $key), array("a\nc")),
  array('zset score with \n', array('ZADD', $key, '1', "a\nb"), 'type=zset&score=1&value=a%0Ab',
    array('score' => '2'), array('ZRANGE', $key, '0', '-1', 'WITHSCORES'), array("a\nb", '2')),

  // Only the edited member may change, not one that looks the same in the form.
  array('set with \r', array('SADD', $key, "a\rb", "a\nb"), 'type=set&value=a%0Db',
    array('value' => 'c'), array('SORT', $key, 'ALPHA'), array("a\nb", 'c')),
  array('set unchanged', array('SADD', $key, "a\rb", "a\nb"), 'type=set&value=a%0Db',
    array(), array('SORT', $key, 'ALPHA'), array("a\nb", "a\rb")),
  array('set with mixed line breaks unchanged', array('SADD', $key, "a\r\nb\nc"), 'type=set&value=a%0D%0Ab%0Ac',
    array(), array('SMEMBERS', $key), array("a\r\nb\nc")),
  array('set 1 to 01', array('SADD', $key, '1'), 'type=set&value=1',
    array('value' => '01'), array('SMEMBERS', $key), array('01')),
  array('set add', array('SADD', $key, ''), 'type=set',
    array('value' => 'new'), array('SORT', $key, 'ALPHA'), array('', 'new')),
  array('zset with \r', array('ZADD', $key, '1', "a\rb", '1', "a\nb"), 'type=zset&score=1&value=a%0Db',
    array('value' => 'c'), array('ZRANGE', $key, '0', '-1', 'WITHSCORES'), array("a\nb", '1', 'c', '1')),
  array('zset score with \r', array('ZADD', $key, '1', "a\rb", '1', "a\nb"), 'type=zset&score=1&value=a%0Db',
    array('score' => '2'), array('ZRANGE', $key, '0', '-1', 'WITHSCORES'), array("a\nb", '1', "a\rb", '2')),
  array('zset add', array('ZADD', $key, '1', ''), 'type=zset',
    array('score' => '2', 'value' => 'new'), array('ZRANGE', $key, '0', '-1', 'WITHSCORES'), array('', '1', 'new', '2')),

  // The form has the decoded value, the member in Redis is encoded.
  array('set with serialization', array('SADD', $json, '{"a":1}'), null,
    array('value' => '{"a":2}'), array('SMEMBERS', $json), array('{"a":2}')),
  array('zset with serialization', array('ZADD', $json, '1', '{"a":1}'), null,
    array('value' => '{"a":2}'), array('ZRANGE', $json, '0', '-1', 'WITHSCORES'), array('{"a":2}', '1')),
  array('zset score with serialization', array('ZADD', $json, '1', '{ "a": 1 }'), null,
    array('score' => '2'), array('ZRANGE', $json, '0', '-1', 'WITHSCORES'), array('{ "a": 1 }', '2')),
);

// A copy of the app, so the real config.inc.php is left alone.
$app = sys_get_temp_dir() . '/phpra-test-' . getmypid();
mkdir("$app/includes", 0700, true);
foreach (array_merge(glob("$root/includes/*.php"), array("$root/edit.php", "$root/view.php")) as $file) {
  copy($file, $app . substr($file, strlen($root)));
}
symlink("$root/vendor", "$app/vendor");
$config = array(
  'servers' => array(array('host' => $host, 'port' => $port)),
  'seperator' => ':', 'keys' => false, 'allow_no_auth' => true, 'maxkeylen' => 100,
  'count_elements_page' => 100,
);
file_put_contents("$app/includes/config.inc.php", '<?php $config = ' . var_export($config, true) . ";
\$config['servers'][0]['serialization'] = array('*:json' => array(
  'save' => function(\$data) { return json_encode(json_decode(\$data)); },
  'load' => function(\$data) { return json_encode(json_decode(\$data), JSON_PRETTY_PRINT); },
));");

$server = proc_open(array(PHP_BINARY, '-S', $web, '-t', $app),
  array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
for ($try = 0; $try < 50 && !($fp = @fsockopen('tcp://' . $web)); ++$try) {
  usleep(100000);
}

foreach ($cases as $case) {
  list($name, $create, $params, $changes, $read, $expected) = $case;
  $key = $create[1];

  foreach (array(-1, 1000) as $ttl) {
    $redis->del($key);
    $redis->executeRaw($create);
    if ($ttl > 0) {
      $redis->expire($key, $ttl);
    }

    if ($params === null) {
      preg_match('/"(edit\.php[^"]*)"/', file_get_contents("http://$web/view.php?s=0&d=0&key=" . urlencode($key)), $link);
      $url = "http://$web/" . html_entity_decode($link[1]);
    } else {
      $url = "http://$web/edit.php?s=0&d=0&key=" . urlencode($key) . '&' . $params;
    }
    $fp   = fopen($url, 'r');
    $page = stream_get_contents($fp);
    $meta = stream_get_meta_data($fp);
    preg_match('/^Set-Cookie: ([^;]+)/mi', implode("\n", $meta['wrapper_data']), $cookie);

    // Send back every field of the form together with the changes.
    preg_match('/<option value="(\w+)"\s+selected/', $page, $type);
    preg_match('/<textarea [^>]*>(?:\r\n|\n)?(.*?)<\/textarea>/s', $page, $value);
    preg_match_all('/<input type="(?:hidden|text)" name="([^"]*)"[^>]*? value="([^"]*)"/', $page, $inputs, PREG_SET_ORDER);
    $post = array('type' => $type[1], 'value' => html_entity_decode($value[1], ENT_QUOTES, 'utf-8'));
    foreach ($inputs as $input) {
      $post[$input[1]] = html_entity_decode($input[2], ENT_QUOTES, 'utf-8');
    }
    // Browsers skip the first line break of a textarea and send all others as \r\n.
    $post = preg_replace('/\r\n|\r|\n/', "\r\n", array_merge($post, $changes));
    file_get_contents($url, false, stream_context_create(array('http' => array(
      'method'  => 'POST',
      'header'  => "Content-Type: application/x-www-form-urlencoded\r\nCookie: $cookie[1]",
      'content' => http_build_query($post),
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
$redis->del('phpra-test:ttl', $json);
unlink("$app/vendor");
array_map('unlink', array_merge(glob("$app/includes/*"), glob("$app/*.php")));
rmdir("$app/includes");
rmdir($app);

if ($failed) {
  exit(1);
}

echo "OK\n";
