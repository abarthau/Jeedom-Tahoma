<?php
/* Serveur Somfy simulé, pour les tests : php -S 127.0.0.1:PORT tests/fake_somfy.php
 * L'état est dans le fichier JSON désigné par FAKE_SOMFY_STATE. */
if (PHP_SAPI != 'cli-server') {
  exit;
}
$file = getenv('FAKE_SOMFY_STATE');
$db = json_decode(file_get_contents($file), true);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = file_get_contents('php://input');
$reply = function ($code, $data) use (&$db, $file, $path, $body) {
  $db['log'][] = array('path' => $path, 'method' => $_SERVER['REQUEST_METHOD'], 'body' => $body, 'code' => $code);
  file_put_contents($file, json_encode($db), LOCK_EX);
  http_response_code($code);
  header('Content-Type: application/json');
  echo is_string($data) ? $data : json_encode($data);
  exit;
};
if (!empty($db['fail'])) {
  $fail = array_shift($db['fail']);
  $reply($fail[0], $fail[1]);
}
if ($path == '/token') {
  parse_str($body, $form);
  $valid = $form['grant_type'] == 'password' && $form['username'] == 'moi@example.com' && $form['password'] == 'p&ss=wörd +%'
    || $form['grant_type'] == 'refresh_token' && $form['refresh_token'] == $db['refresh'];
  if (!$valid) {
    $reply(400, array('message' => 'error.invalid.grant'));
  }
  $db['n']++;
  $db['access'] = 'access' . $db['n'];
  $db['refresh'] = 'refresh' . $db['n'];
  $reply(200, array('access_token' => $db['access'], 'refresh_token' => $db['refresh'], 'expires_in' => 3600));
}
$auth = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
if ($auth !== 'Bearer ' . $db['access']) {
  $reply(401, array('errorCode' => 'RESOURCE_ACCESS_DENIED', 'error' => 'Not authenticated'));
}
$path2 = substr($path, strlen('/api'));
if ($path2 == '/setup') {
  $reply(200, array('devices' => $db['devices']));
}
if ($path2 == '/setup/devices') {
  $reply(200, $db['devices']);
}
if (preg_match('#^/setup/devices/([^/]+)/states$#', $path2, $m)) {
  foreach ($db['devices'] as $device) {
    if ($device['deviceURL'] === rawurldecode($m[1])) {
      $reply(200, $device['states']);
    }
  }
  $reply(400, array('errorCode' => 'NO_SUCH_DEVICE', 'error' => 'No such device'));
}
if ($path2 == '/events/register') {
  $db['listener'] = 'listener' . (++$db['n']);
  $reply(200, array('id' => $db['listener']));
}
if (preg_match('#^/events/([^/]+)/fetch$#', $path2, $m)) {
  if ($m[1] !== $db['listener']) {
    $reply(400, array('errorCode' => 'UNSPECIFIED_ERROR', 'error' => 'No registered event listener'));
  }
  $events = $db['events'];
  $db['events'] = array();
  $reply(200, $events);
}
if ($path2 == '/exec/apply') {
  $db['exec'][] = json_decode($body, true);
  $reply(200, array('execId' => 'exec' . count($db['exec'])));
}
$reply(404, array('error' => 'No such resource'));
