<?php

require_once dirname(__DIR__) . '/includes/functions.inc.php';

$cases = array(
  array('', 'overview.php'),
  array('s=0&d=1', 'overview.php'),
  array('view&s=0&d=1&key=a%26b%3Ac', 'view.php?s=0&d=1&key=a%26b%3Ac'),
  array('overview&s=0&filter=javascript%3A*', 'overview.php?s=0&filter=javascript%3A*'),
  array('view&key=javascript:alert(1);//', 'view.php?key=javascript:alert(1);//'),
  array('javascript:alert(document.cookie);//&s=0', 'overview.php'),
  array('JaVaScRiPt:alert(1);//&s=0', 'overview.php'),
  array('javascript%3Aalert(1)%3B%2F%2F&s=0', 'overview.php'),
  array('data:text/html,<script>alert(1)</script>&s=0', 'overview.php'),
  array('https://example.com/&s=0', 'overview.php'),
  array('HTTPS://example.com/&s=0', 'overview.php'),
  array('//example.com/&s=0', 'overview.php'),
  array('\\\\example.com/&s=0', 'overview.php'),
  array('../view&s=0', 'overview.php'),
  array('/view&s=0', 'overview.php'),
  array('view/../../index&s=0', 'overview.php'),
  array('%76iew&s=0', 'overview.php'),
  array('view.php&s=0', 'overview.php'),
  array('view=javascript:alert(1)&s=0', 'overview.php'),
  array('view=&s=0&d=1&key=a%26b%3Ac', 'view.php?s=0&d=1&key=a%26b%3Ac'),
  array('overview=', 'overview.php'),
  array('view==&s=0', 'overview.php'),
  array('=&s=0', 'overview.php'),
  array('javascript:alert(1)=&s=0', 'overview.php'),
  array('view?key=x&s=0', 'overview.php'),
  array('view#fragment&s=0', 'overview.php'),
  array("\tview&s=0", 'overview.php'),
  array("view\0&s=0", 'overview.php'),
  array('unknown&s=0', 'overview.php'),
  array('index&s=0', 'overview.php'),
  array('login&s=0', 'overview.php'),
  array('logout&s=0', 'overview.php'),
  array('delete&s=0', 'overview.php'),
  array('flush&s=0', 'overview.php'),
  array('save&s=0', 'overview.php')
);

foreach (array('overview', 'info', 'export', 'import', 'edit', 'view', 'rename', 'ttl') as $page) {
  $cases[] = array($page, $page.'.php');
  $cases[] = array($page.'&s=0&d=1', $page.'.php?s=0&d=1');
}

$failed = 0;
foreach ($cases as $case) {
  list($query, $expected) = $case;
  $actual = get_iframe_url($query);
  if ($actual !== $expected) {
    ++$failed;
    fwrite(STDERR, sprintf("FAIL query=%s expected=%s actual=%s\n",
      var_export($query, true), var_export($expected, true), var_export($actual, true)));
  }
}

if ($failed) {
  exit(1);
}

printf("PASS %d iframe URL checks\n", count($cases));
