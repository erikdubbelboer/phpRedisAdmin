<?php

require_once dirname(__DIR__) . '/includes/functions.inc.php';

$values = array('New_Monitor' => 'a', 'key1' => 'b', 'KEY2' => 'c', 42 => 'd');
$cases = array(
  array('', array('New_Monitor', 'key1', 'KEY2', 42)),
  array('key', array('key1', 'KEY2')),
  array('4', array(42)),
  array('0', array()),
  array('missing', array()),
);

$failed = 0;
foreach ($cases as $case) {
  list($filter, $expected) = $case;
  $actual = array_keys(filter_hash_fields($values, $filter));
  if ($actual !== $expected) {
    ++$failed;
    fwrite(STDERR, sprintf("FAIL filter=%s expected=%s actual=%s\n",
      var_export($filter, true), var_export($expected, true), var_export($actual, true)));
  }
}

if ($failed) {
  exit(1);
}

echo "OK\n";
