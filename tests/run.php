<?php
/* Tests du plugin, sans Jeedom ni box : php tests/run.php
 * Nécessite les extensions curl et mbstring. */
if (PHP_SAPI != 'cli') {
  exit;
}
error_reporting(E_ALL);
set_error_handler(function ($_no, $_message, $_file, $_line) {
  if (!(error_reporting() & $_no)) {
    return false; // opérateur @
  }
  throw new ErrorException($_message, 0, $_no, $_file, $_line);
});

$failures = 0;
$count = 0;
function check($_label, $_expected, $_actual) {
  global $failures, $count;
  $count++;
  if ($_expected === $_actual) {
    echo "  ok   $_label\n";
    return;
  }
  $failures++;
  echo "  FAIL $_label\n       attendu : " . json_encode($_expected) . "\n       obtenu  : " . json_encode($_actual) . "\n";
}

/* Arborescence Jeedom temporaire : le plugin inclut ../../../../core/php/core.inc.php */
$root = sys_get_temp_dir() . '/somfytahoma_test_' . getmypid();
mkdir("$root/core/php", 0777, true);
mkdir("$root/plugins/somfytahoma/core/class", 0777, true);
mkdir("$root/plugins/somfytahoma/resources", 0777, true);
copy(__DIR__ . '/jeedom_stub.php', "$root/core/php/core.inc.php");
copy(__DIR__ . '/../resources/overkiz-root-ca-2048.crt', "$root/plugins/somfytahoma/resources/overkiz-root-ca-2048.crt");
foreach (glob(__DIR__ . '/../core/class/*.php') as $source) {
  copy($source, "$root/plugins/somfytahoma/core/class/" . basename($source));
}

/* Serveur simulé */
$stateFile = "$root/state.json";
$devices = json_decode(file_get_contents(__DIR__ . '/devices.json'), true);
file_put_contents($stateFile, json_encode(array('n' => 0, 'access' => '', 'refresh' => '', 'listener' => '', 'events' => array(), 'exec' => array(), 'fail' => array(), 'log' => array(), 'devices' => $devices)));
$probe = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
putenv("FAKE_SOMFY_STATE=$stateFile");
$server = proc_open(array(PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/fake_somfy.php'), array(1 => array('file', "$root/server.log", 'w'), 2 => array('file', "$root/server.log", 'a')), $pipes);
register_shutdown_function(function () use ($server, $root) {
  proc_terminate($server);
  proc_close($server);
  $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($items as $item) {
    $item->isDir() ? rmdir($item) : unlink($item);
  }
  rmdir($root);
});
for ($i = 0; $i < 50 && !($socket = @stream_socket_client("tcp://127.0.0.1:$port", $no, $text, 0.2)); $i++) {
  usleep(50000);
}
is_resource($socket) && fclose($socket);

function server($_changes = null) {
  global $stateFile;
  $state = json_decode(file_get_contents($stateFile), true);
  if ($_changes !== null) {
    $state = array_merge($state, $_changes);
    file_put_contents($stateFile, json_encode($state));
  }
  return $state;
}
function info($_url, $_logicalId) {
  $cmd = somfytahoma::byLogicalId($_url, 'somfytahoma')->getCmd('info', $_logicalId);
  return is_object($cmd) ? $cmd->value : 'absente';
}
function run($_url, $_logicalId, $_options = array()) {
  somfytahoma::byLogicalId($_url, 'somfytahoma')->getCmd('action', $_logicalId)->execute($_options);
  $exec = server()['exec'];
  $last = end($exec);
  return array($last['actions'][0]['deviceURL'], $last['actions'][0]['commands'][0]['name'], $last['actions'][0]['commands'][0]['parameters']);
}
function daemon($_property = null, $_value = null) {
  $reflection = new ReflectionProperty('somfytahoma', 'daemon');
  $reflection->setAccessible(true);
  $daemon = $reflection->getValue();
  if ($_property !== null) {
    $daemon[$_property] = $_value;
    $reflection->setValue(null, $daemon);
  }
  return $daemon;
}
function pull() {
  daemon('next', 0);
  somfytahoma::pull();
}

require "$root/plugins/somfytahoma/core/class/somfytahoma.class.php";
somfytahoma::$clientOptions = array('cloudUrl' => "http://127.0.0.1:$port/api", 'authUrl' => "http://127.0.0.1:$port/token");
const SALON = 'io://1234-5678-9012/11111111';
const CUISINE = 'io://1234-5678-9012/22222222';
const RTS = 'rts://1234-5678-9012/33333333';
const TERRASSE = 'io://1234-5678-9012/44444444';

echo "Configuration\n";
check('identifiants absents', 'nok', somfytahoma::deamon_info()['launchable']);
config::$data = array('mode' => 'cloud', 'username' => 'moi@example.com', 'password' => 'mauvais');
check('configuration complète', 'ok', somfytahoma::deamon_info()['launchable']);
try {
  somfytahoma::getClient()->getDevices();
  $kind = 'aucune erreur';
} catch (somfytahomaException $e) {
  $kind = $e->getKind();
}
check('mauvais mot de passe signalé', 'auth', $kind);
pull();
check('mauvais mot de passe : pause d\'une heure', true, daemon()['next'] - time() > 3500);
$requests = count(server()['log']);
somfytahoma::startFastPolling();
somfytahoma::pull();
check('aucune requête pendant la pause', $requests, count(server()['log']));
cache::$data = array();
daemon('failures', 0);
config::save('password', 'p&ss=wörd +%', 'somfytahoma');

echo "Synchronisation\n";
$other = new eqLogic();
$other->setEqType_name('autre');
$other->setName('Salon');
$other->save();
$result = somfytahoma::sync();
check('équipements créés', array('Salon 2', 'Cuisine', 'Garage RTS', 'Terrasse'), $result['created']);
check('équipements ignorés', array('Box (Pod)', 'Porte de garage (GarageDoor)'), $result['ignored']);
check('position inversée (fermeture 30)', 70, info(SALON, 'position'));
check('ouvert', 1, info(SALON, 'opened'));
check('position favorite', 57, info(SALON, 'my_position'));
check('en mouvement (booléen false)', 0, info(SALON, 'moving'));
check('cuisine fermée', 0, info(CUISINE, 'position'));
check('RTS sans position', 'absente', info(RTS, 'position'));
check('store banne déployé à 40', 40, info(TERRASSE, 'position'));
check('session chiffrée en cache', true, strpos(cache::$data['somfytahoma::session'], 'crypt:') === 0);
$commands = count(cmd::$all);
$salon = somfytahoma::byLogicalId(SALON, 'somfytahoma');
$salon->setName('Mon volet');
$salon->getCmd('action', 'open')->setName('Monter');
$result = somfytahoma::sync();
check('resynchronisation sans doublon', array(array(), $commands), array($result['created'], count(cmd::$all)));
check('noms personnalisés conservés', array('Mon volet', 'Monter'), array($salon->getName(), $salon->getCmd('action', 'open')->getName()));

echo "Commandes\n";
check('ouvrir', array(SALON, 'open', array()), run(SALON, 'open'));
check('fermer', array(SALON, 'close', array()), run(SALON, 'close'));
check('stop', array(SALON, 'stop', array()), run(SALON, 'stop'));
check('my', array(SALON, 'my', array()), run(SALON, 'my'));
check('position 80 = fermeture 20', array(SALON, 'setClosure', array(20)), run(SALON, 'set_position', array('slider' => '80')));
check('position hors limites bornée', array(SALON, 'setClosure', array(0)), run(SALON, 'set_position', array('slider' => 150)));
check('position silencieuse', array(CUISINE, 'setClosureAndLinearSpeed', array(75, 'lowspeed')), run(CUISINE, 'set_position_slow', array('slider' => 25)));
check('RTS ouvrir', array(RTS, 'open', array()), run(RTS, 'open'));
check('banne déployer', array(TERRASSE, 'deploy', array()), run(TERRASSE, 'open'));
check('banne rentrer', array(TERRASSE, 'undeploy', array()), run(TERRASSE, 'close'));
check('banne position 60', array(TERRASSE, 'setDeployment', array(60)), run(TERRASSE, 'set_position', array('slider' => 60)));
$before = count(server()['exec']);
try {
  $salon->getCmd('action', 'set_position')->execute(array());
  $thrown = false;
} catch (InvalidArgumentException $e) {
  $thrown = true;
}
check('position absente refusée, rien envoyé', array(true, $before), array($thrown, count(server()['exec'])));
server(array('fail' => array(array(400, array('errorCode' => 'EXEC_QUEUE_FULL', 'error' => 'Execution queue is full on gateway')))));
check('file pleine : second essai', array(SALON, 'open', array()), run(SALON, 'open'));

echo "Jetons\n";
server(array('access' => 'revoque'));
check('jeton révoqué : reconnexion transparente', array(SALON, 'close', array()), run(SALON, 'close'));
check('commande envoyée une seule fois', $before + 2, count(server()['exec']));
server(array('access' => 'revoque', 'refresh' => 'revoque'));
check('jeton de renouvellement refusé : mot de passe', array(SALON, 'open', array()), run(SALON, 'open'));

echo "Démon\n";
pull();
check('abonnement et premier cycle', array(0, true), array(daemon()['failures'], daemon()['listener'] !== null));
server(array('events' => array(
  array('name' => 'ExecutionRegisteredEvent', 'execId' => 'abc', 'actions' => array(array('deviceURL' => SALON))),
  array('name' => 'DeviceStateChangedEvent', 'deviceURL' => SALON, 'deviceStates' => array(
    array('name' => 'core:MovingState', 'type' => 6, 'value' => 'true'), array('name' => 'core:ClosureState', 'type' => 1, 'value' => '45'))),
  array('name' => 'DeviceStateChangedEvent', 'deviceURL' => 'io://inconnu/1', 'deviceStates' => array()),
  array('name' => 'ExecutionStateChangedEvent', 'execId' => 'abc', 'newState' => 'IN_PROGRESS'),
)));
pull();
check('événements appliqués', array(55, 1, 'En cours'), array(info(SALON, 'position'), info(SALON, 'moving'), info(SALON, 'execution')));
server(array('events' => array(
  array('name' => 'DeviceStateChangedEvent', 'deviceURL' => SALON, 'deviceStates' => array(array('name' => 'core:MovingState', 'type' => 6, 'value' => 'false'))),
  array('name' => 'DeviceUnavailableEvent', 'deviceURL' => CUISINE),
  array('name' => 'ExecutionStateChangedEvent', 'execId' => 'abc', 'newState' => 'FAILED', 'failureType' => 'WHILEEXEC_BLOCKED_BY_HAZARD'),
)));
pull();
check('fin de mouvement (chaîne "false")', 0, info(SALON, 'moving'));
check('échec détaillé', 'Échec WHILEEXEC_BLOCKED_BY_HAZARD', info(SALON, 'execution'));
check('volet indisponible', 0, info(CUISINE, 'available'));
server(array('listener' => 'expire'));
pull();
check('abonnement expiré : oublié sans erreur', array(null, 0), array(daemon()['listener'], daemon()['failures']));
$devices[1]['states'][0]['value'] = 90;
server(array('devices' => $devices));
pull();
check('réabonnement et relecture complète', 10, info(SALON, 'position'));
server(array('fail' => array(array(503, '<html>maintenance</html>'), array(503, ''))));
pull();
$first = daemon()['next'] - time();
pull();
check('panne : délai croissant', true, $first >= 29 && $first <= 30 && daemon()['next'] - time() >= 59);
pull();
check('rétablissement', array(0, true), array(daemon()['failures'], somfytahoma::health()[0]['state']));
$salon->getCmd('action', 'refresh')->execute();
check('rafraîchir', 10, info(SALON, 'position'));
unset($devices[2]);
server(array('devices' => array_values($devices)));
$result = somfytahoma::sync();
check('volet retiré de la box : signalé, non supprimé', array(array('Cuisine'), true), array($result['missing'], is_object(somfytahoma::byLogicalId(CUISINE, 'somfytahoma'))));

echo "\n$count vérifications, $failures échec(s)\n";
exit($failures ? 1 : 0);
