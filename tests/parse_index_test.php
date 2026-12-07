<?php

require_once dirname(__DIR__) . '/includes/functions.inc.php';

$cases = array(
  array('0', 0),
  array('1', 1),
  array('15', 15),
  array('007', 7),
  array('', null),
  array('1.0', null),
  array('0.0', null),
  array(' 0', null),
  array("0\n", null),
  array('0e0', null),
  array('+1', null),
  array('-1', null),
  array('0x1', null),
  array('1a', null),
  array(array('1'), null),
  array(1, null),
  array(null, null)
);

$failed = 0;
foreach ($cases as $case) {
  list($value, $expected) = $case;
  $actual = parse_index($value);
  if ($actual !== $expected) {
    ++$failed;
    fwrite(STDERR, sprintf("FAIL value=%s expected=%s actual=%s\n",
      var_export($value, true), var_export($expected, true), var_export($actual, true)));
  }
}

if ($failed) {
  exit(1);
}

printf("PASS %d index checks\n", count($cases));
