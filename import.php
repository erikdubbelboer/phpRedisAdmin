<?php

require_once 'includes/common.inc.php';
global $redis, $config, $csrfToken, $server;

// Undo redis_cli_escape() from export.php. Also understands the addslashes()
// style used by older exports: \\ \" \' and \0.
function redis_cli_unescape($s) {
  return preg_replace_callback('/\\\\(x[0-9a-fA-F]{2}|.)/s', function ($m) {
    $c = $m[1];
    if (strlen($c) == 3) {
      return chr(hexdec(substr($c, 1)));
    }

    return strtr($c, array('n' => "\n", 'r' => "\r", 't' => "\t", 'a' => "\x07", 'b' => "\x08", '0' => "\0"));
  }, $s);
}

// This mess could need some cleanup!
if (isset($_POST['commands'])) {
  // Append some spaces at the end to make sure we always have enough arguments for the last function.
  $commands = str_getcsv(str_replace(array("\r", "\n"), array('', ' '), $_POST['commands']).'    ', ' ', '"', '\\');

  foreach ($commands as &$command) {
    $command = redis_cli_unescape($command);
  }
  unset($command);

  // Authorize every target before the first Redis command. This prevents a
  // rejected import from leaving earlier, allowed commands partially applied.
  for ($i = 0; $i < count($commands); ++$i) {
    if (empty($commands[$i])) {
      continue;
    }

    $command = strtoupper($commands[$i]);
    switch ($command) {
      case 'HSET':
      case 'LSET':
      case 'ZADD':
        require_key_in_server_filter($commands[$i+1]);
        $i += 3;
        break;

      case 'SET':
      case 'LPUSH':
      case 'RPUSH':
      case 'SADD':
        require_key_in_server_filter($commands[$i+1]);
        $i += 2;
        break;
    }
  }

  for ($i = 0; $i < count($commands); ++$i) {
    if (empty($commands[$i])) {
      continue;
    }

    $commands[$i] = strtoupper($commands[$i]);

    switch ($commands[$i]) {
      case 'SET': {
        $redis->set($commands[$i+1], $commands[$i+2]);
        $i += 2;
        break;
      }

      case 'HSET': {
        $redis->hSet($commands[$i+1], $commands[$i+2], $commands[$i+3]);
        $i += 3;
        break;
      }

      case 'LPUSH': {
        $redis->lPush($commands[$i+1], $commands[$i+2]);
        $i += 2;
        break;
      }

      case 'RPUSH': {
        $redis->rPush($commands[$i+1], $commands[$i+2]);
        $i += 2;
        break;
      }

      case 'LSET': {
        $redis->lSet($commands[$i+1], $commands[$i+2], $commands[$i+3]);
        $i += 3;
        break;
      }

      case 'SADD': {
        $redis->sAdd($commands[$i+1], $commands[$i+2]);
        $i += 2;
        break;
      }

      case 'ZADD': {
        $redis->zAdd($commands[$i+1], $commands[$i+2], $commands[$i+3]);
        $i += 3;
        break;
      }
    }
  }


  // Refresh the top so the key tree is updated.
  require 'includes/header.inc.php';

  ?>
  <script nonce="<?php echo $cspNonce; ?>">
  top.location.href = top.location.pathname+'?overview&s=<?php echo $server['id']?>&d=<?php echo $server['db']?>';
  </script>
  <?php

  require 'includes/footer.inc.php';
  die;
}




$page['css'][] = 'frame';
$page['js'][]  = 'frame';

require 'includes/header.inc.php';

?>
<h2>Import</h2>
<form action="<?php echo format_html(getRelativePath('import.php'))?>" method="post">
<input type="hidden" name="csrf" value="<?php echo $csrfToken; ?>" />

<p>
<label for="commands">Commands:<br>
<br>
<span class="info">
Valid are:<br>
SET<br>
HSET<br>
LPUSH<br>
RPUSH<br>
LSET<br>
SADD<br>
ZADD
</span>
</label>
<textarea name="commands" id="commands" cols="80" rows="20"></textarea>
</p>

<input type="submit" class="button" value="Import">

</form>
<?php

require 'includes/footer.inc.php';

?>
