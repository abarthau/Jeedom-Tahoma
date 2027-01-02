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

foreach (array('dashboard', 'mobile') as $version) {
  mkdir("$root/plugins/somfytahoma/core/template/$version", 0777, true);
  copy(__DIR__ . "/../core/template/$version/somfytahoma.html", "$root/plugins/somfytahoma/core/template/$version/somfytahoma.html");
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
  $reflection = new ReflectionProperty('somfytahoma', '_daemon');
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
somfytahoma::$_clientOptions = array('cloudUrl' => "http://127.0.0.1:$port/api", 'authUrl' => "http://127.0.0.1:$port/token");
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
check('échec détaillé', 'Échec : volet bloqué ou obstacle détecté', info(SALON, 'execution'));
check('info « En échec »', 1, info(SALON, 'failed'));
check('message Jeedom créé', array('[Mon volet] : la commande a échoué (volet bloqué ou obstacle détecté)'), array_column(message::$all, 1));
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

echo "Groupes\n";
$group = null;
foreach (somfytahoma::byType('somfytahoma') as $eqLogic) {
  if ($eqLogic->isGroup()) {
    $group = $eqLogic;
  }
}
function names($_group) {
  return array_map(function ($_member) {
    return $_member->getName();
  }, $_group->getMembers());
}
/** Nombre d'ordres envoyés, puis commandes du dernier ordre par équipement */
function executions($_action) {
  $before = count(server()['exec']);
  $_action();
  $exec = server()['exec'];
  $commands = array();
  foreach (end($exec)['actions'] as $action) {
    $commands[$action['deviceURL']] = array($action['commands'][0]['name'], $action['commands'][0]['parameters']);
  }
  ksort($commands);
  return array(count($exec) - $before, $commands);
}
function runGroup($_group, $_logicalId, $_options = array()) {
  return executions(function () use ($_group, $_logicalId, $_options) {
    $_group->getCmd('action', $_logicalId)->execute($_options);
  });
}
$cuisine = somfytahoma::byLogicalId(CUISINE, 'somfytahoma');
check('« Tous les volets » créé, sans le store', array('Tous les volets', array('Cuisine', 'Garage RTS', 'Mon volet')), array($group->getName(), names($group)));
check('un seul ordre pour tous', array(1, array(SALON => array('close', array()), CUISINE => array('close', array()), RTS => array('close', array()))), runGroup($group, 'close'));
check('position 30 : RTS ignoré', array(1, array(SALON => array('setClosure', array(70)), CUISINE => array('setClosure', array(70)))), runGroup($group, 'set_position', array('slider' => 30)));
check('position 0 : RTS fermé', array('close', array()), runGroup($group, 'set_position', array('slider' => 0))[1][RTS]);
$cuisine->setIsEnable(0);
check('volet désactivé exclu', array('Garage RTS', 'Mon volet'), names($group));
$cuisine->setIsEnable(1);
server(array('events' => array(
  array('name' => 'DeviceStateChangedEvent', 'deviceURL' => SALON, 'deviceStates' => array(array('name' => 'core:ClosureState', 'type' => 1, 'value' => '50'), array('name' => 'core:OpenClosedState', 'type' => 3, 'value' => 'open'))),
  array('name' => 'DeviceAvailableEvent', 'deviceURL' => CUISINE),
)));
pull();
check('état du groupe : moyenne, ouverts', array(25, 1, 1, 1), array($group->infoValue('position'), $group->infoValue('open_count'), $group->infoValue('opened'), $group->infoValue('available')));

message::$all = array();
$salon->checkAndUpdateCmd('failed', 1);
server(array('events' => array(
  array('name' => 'ExecutionRegisteredEvent', 'execId' => 'grp', 'actions' => array(array('deviceURL' => SALON), array('deviceURL' => CUISINE), array('deviceURL' => RTS))),
  array('name' => 'ExecutionStateChangedEvent', 'execId' => 'grp', 'newState' => 'FAILED', 'failureType' => 'ACTUATORNOANSWER', 'failedCommands' => array(array('deviceURL' => CUISINE, 'failureType' => 'ACTUATORNOANSWER'))),
)));
pull();
check('échec partiel : seul le volet fautif', array(0, 1, 0, 1), array(info(SALON, 'failed'), info(CUISINE, 'failed'), info(RTS, 'failed'), $group->infoValue('failed')));
check('un seul message, au bon nom', array('[Cuisine] : la commande a échoué (le moteur ne répond pas)'), array_column(message::$all, 1));
server(array('events' => array(
  array('name' => 'ExecutionRegisteredEvent', 'execId' => 'c1', 'actions' => array(array('deviceURL' => SALON))),
  array('name' => 'ExecutionStateChangedEvent', 'execId' => 'c1', 'newState' => 'FAILED', 'failureType' => 'CMDCANCELLED'),
)));
pull();
check('arrêt volontaire : ni échec ni message', array('Interrompu', 0, 1), array(info(SALON, 'execution'), info(SALON, 'failed'), count(message::$all)));

config::$data['alertFailure'] = 0;
message::$all = array();
server(array('fail' => array(array(500, ''))));
try {
  $group->getCmd('action', 'open')->execute();
  $thrown = false;
} catch (somfytahomaException $e) {
  $thrown = true;
}
check('Somfy injoignable : erreur, échec, pas de message si désactivé', array(true, 1, array()), array($thrown, info(SALON, 'failed'), message::$all));
config::$data['alertFailure'] = 1;

$custom = new somfytahoma();
$custom->setEqType_name('somfytahoma');
$custom->setName('Étage');
$custom->save();
try {
  $custom->getCmd('action', 'open')->execute();
  $thrown = false;
} catch (Exception $e) {
  $thrown = true;
}
check('groupe vide : erreur claire', true, $thrown);
$custom->setConfiguration('member', array($salon->getId() => '1', $cuisine->getId() => '0', 999 => '1'));
$custom->save();
check('groupe personnalisé', array(array('Mon volet'), 50), array(names($custom), $custom->infoValue('position')));
check('groupe non signalé absent de la box', array('Cuisine'), somfytahoma::sync()['missing']);
eqLogic::$all = array_values(array_filter(eqLogic::$all, function ($_eqLogic) use ($group) {
  return $_eqLogic !== $group;
}));
somfytahoma::sync();
check('groupe supprimé : non recréé', false, in_array('Tous les volets', array_map(function ($_eqLogic) {
  return $_eqLogic->getName();
}, eqLogic::$all)));
eqLogic::$all[] = $group;

echo "Cadence de lecture\n";
pull();
cache::set('somfytahoma::fastUntil', time() + 90);
server(array('events' => array(
  array('name' => 'ExecutionRegisteredEvent', 'execId' => 'a', 'actions' => array(array('deviceURL' => SALON))),
  array('name' => 'ExecutionRegisteredEvent', 'execId' => 'b', 'actions' => array(array('deviceURL' => RTS))),
  array('name' => 'ExecutionStateChangedEvent', 'execId' => 'b', 'newState' => 'COMPLETED'),
)));
pull();
check('un volet bouge encore : lecture rapide', true, cache::byKey('somfytahoma::fastUntil')->getValue(0) - time() > 60);
server(array('events' => array(array('name' => 'ExecutionStateChangedEvent', 'execId' => 'a', 'newState' => 'COMPLETED'))));
pull();
check('tout est arrêté : lecture lente sous 6 s', true, cache::byKey('somfytahoma::fastUntil')->getValue(0) - time() <= 6);
check('succès : échec effacé', array('Terminé', 0), array(info(SALON, 'execution'), info(SALON, 'failed')));

echo "Mise à niveau depuis la 1.0.0\n";
cmd::$all = array_values(array_filter(cmd::$all, function ($_cmd) {
  return $_cmd->getLogicalId() != 'failed';
}));
foreach (cmd::$all as $cmd) {
  unset($cmd->data['Display']);
}
$salon->getCmd('action', 'refresh')->setDisplay('icon', '<i class="mon-icone"></i>');
config::$data['iconsAdded'] = 0;
eqLogic::$all = array_values(array_filter(eqLogic::$all, function ($_eqLogic) {
  return !($_eqLogic instanceof somfytahoma) || !$_eqLogic->isGroup();
}));
config::$data['allGroupCreated'] = 0;
somfytahoma::upgrade();
$last = end(eqLogic::$all);
check('commande et groupe ajoutés', array(0, 'Tous les volets'), array(info(SALON, 'failed'), $last->getName()));

$icon = function ($_type, $_logicalId) use ($salon) {
  $cmd = $salon->getCmd($_type, $_logicalId);
  return array($cmd->getDisplay('icon'), $cmd->getDisplay('showIconAndNamedashboard'));
};
check('symbole seul sur les boutons', array('<i class="fas fa-arrow-up"></i>', ''), $icon('action', 'open'));
check('symbole et nom ailleurs', array('<i class="fas fa-signal"></i>', 1), $icon('info', 'rssi'));
check('symbole déjà choisi conservé', array('<i class="mon-icone"></i>', ''), $icon('action', 'refresh'));
$missing = array();
foreach (cmd::$all as $cmd) {
  // Un équipement supprimé plus haut laisse ses commandes dans le simulateur
  if (is_object($cmd->getEqLogic()) && $cmd->getDisplay('icon') == '') {
    $missing[] = $cmd->getLogicalId();
  }
}
check('aucune commande sans symbole', array(), $missing);
$salon->getCmd('info', 'rssi')->setDisplay('icon', '');
somfytahoma::upgrade();
check('symbole retiré par l\'utilisateur : pas remis', '', $icon('info', 'rssi')[0]);

echo "Tuile et Santé\n";
$html = $salon->toHtml('dashboard');
check('tous les repères remplacés', 0, preg_match_all('/#[a-z_]+#/i', $html . $last->toHtml('mobile')));
check('boutons et curseur', array(4, 1), array(substr_count($html, 'class="stBtn'), substr_count($html, 'class="stSlider"')));
$ends = function ($_eqLogic) {
  return preg_match('/<div class="stSide[^>]*><span>(.*?)<\/span>.*<span>(.*?)<\/span>/', $_eqLogic->toHtml('mobile'), $match) ? array_slice($match, 1) : null;
};
check('curseur vertical : ouvert en haut, fermé en bas', array('Ouvert', 'Fermé'), $ends($salon));
check('store banne : rentré en haut, déployé en bas', array('Rentré', 'Déployé'), $ends(somfytahoma::byLogicalId(TERRASSE, 'somfytahoma')));
check('volet RTS : pas de curseur', null, $ends(somfytahoma::byLogicalId(RTS, 'somfytahoma')));
$hideable = array();
foreach (array('position' => array('info', 'stWindow'), 'opened' => array('info', 'stStatus'), 'set_position' => array('action', 'stSide'), 'open' => array('action', 'stBtn cursor'), 'my' => array('action', 'stBtn cursor')) as $logicalId => $definition) {
  $hideable[$logicalId] = substr_count($html, 'class="' . $definition[1] . ' cmd" data-cmd_id="' . $salon->getCmd($definition[0], $logicalId)->getId() . '"');
}
check('chaque élément peut être masqué par un design', array('position' => 1, 'opened' => 1, 'set_position' => 1, 'open' => 1, 'my' => 1), $hideable);
$my = $salon->getCmd('action', 'my');
check('symbole vent sur la position favorite', 1, substr_count($html, 'fa-wind'));
$my->setDisplay('icon', '<i class="fas fa-star"></i>');
$my->setIsVisible(0);
somfytahoma::upgrade();
check('mise à niveau : étoile remplacée et bouton affiché', array('<i class="fas fa-wind"></i>', 1), array($my->getDisplay('icon'), (int) $my->getIsVisible()));
$my->setIsVisible(0);
somfytahoma::upgrade();
check('masqué ensuite : reste masqué', 0, (int) $my->getIsVisible());
$my->setDisplay('icon', '<i class="mon-icone"></i>');
somfytahoma::upgrade();
check('symbole personnel conservé', array('<i class="mon-icone"></i>', 0), array($my->getDisplay('icon'), (int) $my->getIsVisible()));
$my->setDisplay('icon', '<i class="fas fa-wind"></i>');
$my->setIsVisible(1);
$styles = array();
foreach (array('dashboard', 'mobile') as $version) {
  preg_match('/<style>.*<\/script>/s', file_get_contents(dirname(__DIR__) . "/core/template/$version/somfytahoma.html"), $match);
  $styles[] = $match[0];
}
check('même style et même script sur mobile', true, $styles[0] === $styles[1]);
$salon->getCmd('action', 'my')->setIsVisible(0);
check('commande masquée absente de la tuile', 3, substr_count($salon->toHtml('dashboard'), 'class="stBtn'));
$salon->getCmd('action', 'my')->setIsVisible(1);
$salon->setDisplay('widgetTmpl', 0);
check('retour possible à la tuile standard', 'tuile standard', $salon->toHtml('dashboard'));
$salon->setDisplay('widgetTmpl', 1);
$slat = function ($_eqLogic) {
  return preg_match('/style="--st-slat:(#\w+);--st-grain:(#\w+);--st-joint:(#\w+);"/', $_eqLogic->toHtml('dashboard'), $match) ? array_slice($match, 1) : null;
};
$terrasse = somfytahoma::byLogicalId(TERRASSE, 'somfytahoma');
check('couleur d\'origine', '#e4e9ed', $slat($salon)[0]);
config::$data['flapColor'] = 'wood_golden';
check('couleur par défaut du plugin', '#b97b3b', $slat($salon)[0]);
check('store banne : toile conservée', null, $slat($terrasse));
$salon->setConfiguration('flapColor', 'wood_dark');
check('couleur propre au volet', array('#74492b', '#b97b3b'), array($slat($salon)[0], $slat($cuisine)[0]));
$cuisine->setConfiguration('flapColor', 'custom');
$cuisine->setConfiguration('flapCustom', '#336699');
check('couleur personnalisée, joint assombri', array('#336699', '#336699', '#1f3d5c'), $slat($cuisine));
$cuisine->setConfiguration('flapCustom', '"><script>');
check('couleur invalide ignorée', '#e4e9ed', $slat($cuisine)[0]);
$cuisine->setConfiguration('flapColor', 'wood_light');
$cuisine->checkAndUpdateCmd('available', 0);
check('santé : volets injoignables', array(1, 'Cuisine', false), array(somfytahoma::health()[1]['result'], somfytahoma::health()[1]['advice'], somfytahoma::health()[1]['state']));

// DB::getFields de Jeedom prend pour une colonne toute propriété, même statique, sans « _ » au début
$columns = array();
foreach (array('somfytahoma', 'somfytahomaCmd') as $class) {
  foreach ((new ReflectionClass($class))->getProperties() as $property) {
    if ($property->getDeclaringClass()->getName() == $class && $property->getName()[0] != '_') {
      $columns[] = $class . '::' . $property->getName();
    }
  }
}
check('aucune propriété prise pour une colonne de la base', array(), $columns);

$image = function ($_eqLogic) {
  return basename($_eqLogic->getImage(), '.svg');
};
check('image selon le type', array('volet', 'banne', 'groupe'), array($image($salon), $image(somfytahoma::byLogicalId(TERRASSE, 'somfytahoma')), $image($last)));
$withoutImage = array();
foreach (array_keys(somfytahomaMapper::SUPPORTED) as $type) {
  if (!isset(somfytahomaMapper::IMAGES[$type]) || !is_file(dirname(__DIR__) . '/core/img/' . somfytahomaMapper::IMAGES[$type] . '.svg')) {
    $withoutImage[] = $type;
  }
}
check('une image pour chaque type accepté', array(), $withoutImage);

echo "Position favorite des volets ogp\n";
$ogp = function (array $_aliases) {
  return array('definition' => array('uiClass' => 'Shutter', 'commands' => array(array('commandName' => 'goToAlias'), array('commandName' => 'setClosure'), array('commandName' => 'open'))),
    'attributes' => array(array('name' => 'core:SupportedAliases', 'type' => 10, 'value' => $_aliases)));
};
$favorite = array('id' => 1, 'type' => 'favorite1', 'features' => array('a'));
$vent = array('id' => '55299', 'type' => 'ventilation', 'features' => array('openClosePosition'));
check('favorite avant ventilation', array('1', '55299', ''), array(somfytahomaMapper::myAlias($ogp(array($vent, $favorite))), somfytahomaMapper::myAlias($ogp(array($vent))), somfytahomaMapper::myAlias($ogp(array()))));
check('numéro le plus complet', '7', somfytahomaMapper::myAlias($ogp(array($favorite, array('id' => 7, 'type' => 'favorite1', 'features' => array('a', 'b'))))));
check('sans position nommée : pas de commande', false, isset(somfytahomaMapper::actions($ogp(array()))['my']));
$shutter = new somfytahoma();
$shutter->setEqType_name('somfytahoma');
$shutter->setLogicalId(SALON);
$shutter->setName('Volet ogp');
$shutter->setIsEnable(1);
$shutter->setConfiguration('uiClass', 'Shutter');
$shutter->save();
$winds = function () use ($shutter) {
  return substr_count($shutter->toHtml('dashboard'), 'fa-wind');
};
$press = function () use ($shutter) {
  $prepare = new ReflectionMethod('somfytahoma', 'prepareCommand');
  $prepare->setAccessible(true);
  return $prepare->invoke($shutter, 'my', null);
};
$shutter->createCommands($ogp(array()));
check('ni position ni réglage : pas de bouton', array(0, null), array($winds(), $press()));
$shutter->setConfiguration('ventPosition', '15');
$shutter->save();
check('position réglée : bouton et ordre', array(1, array('name' => 'setClosure', 'parameters' => array(85))), array($winds(), $press()));
$shutter->setConfiguration('ventPosition', '');
$shutter->save();
check('réglage effacé : bouton retiré', array(0, null), array($winds(), $press()));
$shutter->createCommands($ogp(array($vent)));
check('synchronisation : position du volet', array(1, array('name' => 'goToAlias', 'parameters' => array('55299'))), array($winds(), $press()));
$shutter->createCommands($ogp(array($vent, $favorite)));
check('numéro mis à jour', array('1'), $press()['parameters']);
eqLogic::$all = array_values(array_filter(eqLogic::$all, function ($_eqLogic) use ($shutter) {
  return $_eqLogic !== $shutter;
}));

echo "Vitesse lente\n";
$options = function ($_supported) {
  $device = array('definition' => array('uiClass' => 'Shutter', 'commands' => array(array('commandName' => 'activateOption'), array('commandName' => 'deactivateOption'), array('commandName' => 'open'))));
  if ($_supported !== null) {
    $device['attributes'] = array(array('name' => 'core:SupportedOptions', 'type' => 10, 'value' => $_supported));
  }
  return $device;
};
$has = function ($_supported) use ($options) {
  return isset(somfytahomaMapper::actions($options($_supported))['silent_on']);
};
check('acceptée si annoncée ou inconnue, pas si exclue', array(true, true, false), array($has(array('silence')), $has(null), $has(array('boost'))));
$silentState = function ($_value) {
  return somfytahomaMapper::infos('Shutter', array(array('name' => 'core:ActivatedOptionsState', 'type' => 10, 'value' => $_value)))['silent'];
};
check('état lu, tableau ou texte', array(1, 0, 1), array($silentState(array('silence')), $silentState(array()), $silentState('["silence"]')));
check('volet sans cette option : pas de bouton', 0, substr_count($last->toHtml('dashboard'), 'stBtn stSilent'));
$salon->createCommands($options(null));
somfytahoma::refreshGroups();
check('bouton sur le volet et sur le groupe', array(1, 1), array(substr_count($salon->toHtml('dashboard'), 'stBtn stSilent'), substr_count($last->toHtml('dashboard'), 'stBtn stSilent')));
check('activer', array(SALON, 'activateOption', array('silence')), run(SALON, 'silent_on'));
check('état suivi sur le volet et le groupe', array(1, 1), array((int) info(SALON, 'silent'), (int) $last->infoValue('silent')));
check('groupe : seuls les volets concernés', array(1, array(SALON => array('deactivateOption', array('silence')))), runGroup($last, 'silent_off'));
check('désactivée', array(0, 0), array((int) info(SALON, 'silent'), (int) $last->infoValue('silent')));

echo "Widgets de groupe\n";
$last->setConfiguration('tile', array('layout' => 'windows', 'width' => '640', 'height' => '220', 'columns' => '2', 'title' => 'Étage <ouest>', 'background' => '#102030', 'opacity' => '50', 'text' => 'rouge;}', 'hideSlider' => '1', 'memberButtons' => '1', 'click' => 'toggle', 'winHeight' => 'abc'));
$last->setConfiguration('memberOrder', array($salon->getId() => '1', $cuisine->getId() => '', somfytahoma::byLogicalId(RTS, 'somfytahoma')->getId() => '2'));
$last->setConfiguration('memberName', array($salon->getId() => 'Chambre "A"'));
check('ordre choisi', array('Mon volet', 'Garage RTS', 'Cuisine'), names($last));
$html = $last->toHtml('dashboard');
check('un dessin par volet', 3, substr_count($html, 'class="stWindow"'));
check('façade : masquer la position ne retire que les pourcentages', 3, substr_count($html, 'class="stValue cmd" data-cmd_id="' . $last->getCmd('info', 'position')->getId() . '"'));
check('taille verrouillée en pixels', true, strpos($html, 'min-width:640px !important;max-width:640px !important;min-height:220px !important;max-height:220px !important;') !== false);
check('poignée de redimensionnement retirée', false, strpos($html, 'allowResize'));
check('taille ignorée sur mobile', false, strpos($last->toHtml('mobile'), '640px'));
check('fond translucide', true, strpos($html, 'rgba(16,32,48,0.5)') !== false);
check('valeurs invalides écartées', array(false, false), array(strpos($html, 'rouge'), strpos($html, '--st-win-height:abc')));
check('titre et noms échappés', array(true, true, false), array(strpos($html, 'Étage &lt;ouest&gt;') !== false, strpos($html, 'Chambre &quot;A&quot;') !== false, strpos($html, '<ouest>')));
check('boutons par volet et de groupe', 4 * 4, substr_count($html, 'class="stBtn cursor'));
check('curseur masqué', 0, substr_count($html, 'class="stSlider"'));
check('tous les repères remplacés', 0, preg_match_all('/#[a-z_]+#/i', $html));
$preview = $last->previewHtml(array('tile' => array('layout' => 'list')));
check('aperçu : réglages non sauvegardés appliqués', true, strpos($preview, 'stLayout-list') !== false);
check('aperçu : invisible pour la sauvegarde Jeedom', 0, preg_match('/class="(eqLogic|cmd)[ "]/', $preview));
$last->setConfiguration('tile', array('title' => 'Ouest'));
$settings = array('tile' => array('layout' => 'list', 'title' => 'Autre', 'width' => '300', 'inconnu' => 'x', 'gap' => array('x')), 'flapColor' => 'white', 'member' => array('1' => '1'));
check('réglages appliqués aux équipements choisis, sans les inconnus', 2, somfytahoma::applyTile(array($last->getId(), $cuisine->getId(), $cuisine->getId(), '99999'), $settings));
$copied = $last->getConfiguration('tile');
check('réglages copiés', array('list', '300', '', 'white'), array($copied['layout'], $copied['width'], $copied['gap'], $last->getConfiguration('flapColor')));
check('titre de la destination conservé', array('Ouest', false), array($copied['title'], isset($copied['inconnu'])));
check('volets du groupe conservés', array('Mon volet', 'Garage RTS', 'Cuisine'), names($last));
somfytahoma::saveTileTemplate(' Façade ', $settings);
somfytahoma::saveTileTemplate('1', array());
somfytahoma::saveTileTemplate('Façade', array('tile' => array('layout' => 'windows', 'title' => 'x')));
$templates = somfytahoma::getTileTemplates();
check('modèles : même nom remplacé', array('1', 'Façade'), array_column($templates, 'name'));
check('modèle : réglages gardés, sans le titre', array('windows', false), array($templates[1]['settings']['tile']['layout'], isset($templates[1]['settings']['tile']['title'])));
check('modèle supprimé', array('Façade'), array_column(somfytahoma::removeTileTemplate('1'), 'name'));
$refused = '';
try {
  somfytahoma::saveTileTemplate('  ', $settings);
} catch (Exception $e) {
  $refused = $e->getMessage();
}
check('modèle sans nom refusé', 'Donnez un nom au modèle', $refused);

$empty = new somfytahoma();
$empty->setEqType_name('somfytahoma');
$empty->setName('Vide');
$empty->save();
$empty->setConfiguration('tile', array('layout' => 'windows'));
check('groupe vide affichable', true, strpos($empty->toHtml('dashboard'), '--st-columns:1;') !== false);

echo "Volets externes\n";
$other = function ($_name, array $_cmds) {
  $eqLogic = new eqLogic();
  $eqLogic->setEqType_name('zwavejs');
  $eqLogic->setName($_name);
  $eqLogic->setIsEnable(1);
  $eqLogic->save();
  $cmds = array();
  foreach ($_cmds as $logicalId => $definition) {
    $cmd = new otherCmd();
    $cmd->setEqLogic_id($eqLogic->getId());
    $cmd->setLogicalId($logicalId);
    $cmd->setName($logicalId);
    $cmd->setType($definition[0]);
    $cmd->setSubType($definition[1]);
    $cmd->setGeneric_type($definition[2]);
    if (isset($definition[3])) {
      $cmd->setConfiguration('maxValue', $definition[3]);
    }
    $cmd->save();
    $cmds[$logicalId] = $cmd;
  }
  return array($eqLogic, $cmds);
};
$sent = function ($_cmd, $_options = array()) {
  otherCmd::$sent = array();
  $_cmd->execute($_options);
  return otherCmd::$sent;
};
list($zwave, $z) = $other('Chambre', array('up' => array('action', 'other', 'FLAP_UP'), 'halt' => array('action', 'other', 'FLAP_STOP'), 'down' => array('action', 'other', 'FLAP_DOWN'), 'level' => array('action', 'slider', 'FLAP_SLIDER', 99), 'state' => array('info', 'numeric', 'FLAP_STATE', 99)));
list($radio, $r) = $other('Bureau', array('up' => array('action', 'other', 'FLAP_UP'), 'down' => array('action', 'other', 'FLAP_DOWN')));
$other('Porte', array('state' => array('info', 'binary', 'FLAP_STATE')));
$z['state']->value = 50;
$found = somfytahoma::findExternal();
check('volets des autres plugins trouvés, sans les Somfy ni un état seul', array('Chambre', 'Bureau'), array_values(array_map(function ($_shutter) {
  return $_shutter['eqLogic']->getName();
}, $found)));
$chambre = somfytahoma::addExternal('Chambre', $found[$zwave->getId()]['links']);
check('nom déjà pris : numéroté', 'Chambre 2', $chambre->getName());
check('déjà ajouté : signalé', array(true, false), array_column(somfytahoma::findExternal(), 'used'));
check('position reprise dès l\'ajout (50 sur 99)', array(51, 1), array($chambre->infoValue('position'), $chambre->infoValue('opened')));
listener::fire($z['state'], 99);
check('position suivie, 99 = ouvert', 100, $chambre->infoValue('position'));
listener::fire($z['state'], 0);
check('fermé', array(0, 0), array($chambre->infoValue('position'), $chambre->infoValue('opened')));
check('ordres relayés', array(array('up', null)), $sent($chambre->getCmd('action', 'open')));
check('position convertie à l\'échelle d\'origine', array(array('level', 50)), $sent($chambre->getCmd('action', 'set_position'), array('slider' => 50)));
$chambre->setConfiguration('invert', 1);
$chambre->save();
check('position inversée, lecture et ordre', array(100, array(array('level', 99))), array($chambre->infoValue('position'), $sent($chambre->getCmd('action', 'set_position'), array('slider' => 0))));
$chambre->setConfiguration('invert', 0);
$chambre->save();
$chambre->setConfiguration('ventPosition', '20');
$chambre->save();
check('volet externe : position d\'aération', array(1, array(array('level', 20))), array(substr_count($chambre->toHtml('dashboard'), 'fa-wind'), $sent($chambre->getCmd('action', 'my'))));
$chambre->setConfiguration('ventPosition', '');
$chambre->save();
check('une seule écoute par volet', 1, count(listener::$all));

$bureau = somfytahoma::addExternal('Bureau', $found[$radio->getId()]['links']);
check('sans position ni stop : commandes absentes', array(false, false, false), array($bureau->getCmd('info', 'position'), $bureau->getCmd('action', 'stop'), $bureau->getCmd('action', 'set_position')));
$html = $bureau->toHtml('dashboard');
check('même tuile que les Somfy', array(1, 2), array(substr_count($html, 'class="stWindow'), substr_count($html, 'class="stBtn')));
$bureau->setConfiguration('estimate', 1);
$bureau->save();
$sent($bureau->getCmd('action', 'open'));
check('position supposée après un ordre', array(100, 1), array($bureau->infoValue('position'), $bureau->infoValue('opened')));
$bureau->setConfiguration('estimate', 0);
check('position supposée oubliée sans l\'option', null, $bureau->infoValue('position'));

$mixed = new somfytahoma();
$mixed->setEqType_name('somfytahoma');
$mixed->setName('Étage ouest');
$mixed->save();
$mixed->setConfiguration('member', array($salon->getId() => '1', $chambre->getId() => '1', $bureau->getId() => '1'));
$mixed->save();
otherCmd::$sent = array();
$order = executions(function () use ($mixed) {
  $mixed->getCmd('action', 'close')->execute();
});
check('groupe mixte : un ordre Somfy et les autres relayés', array(1, array(SALON), array(array('down', null), array('down', null))), array($order[0], array_keys($order[1]), otherCmd::$sent));
otherCmd::$sent = array();
$order = executions(function () use ($mixed) {
  $mixed->getCmd('action', 'set_position')->execute(array('slider' => 40));
});
check('position 40 : volet sans réglage ignoré', array(1, array(array('level', 40))), array($order[0], otherCmd::$sent));
otherCmd::$error = 'module absent';
$thrown = '';
$order = executions(function () use ($mixed, &$thrown) {
  try {
    $mixed->getCmd('action', 'open')->execute();
  } catch (Exception $e) {
    $thrown = $e->getMessage();
  }
});
check('un volet externe en panne ne retient pas les Somfy', array(1, true, 1, 1), array($order[0], strpos($thrown, 'module absent') !== false, $chambre->infoValue('failed'), $mixed->infoValue('failed')));
otherCmd::$error = '';
$sent($chambre->getCmd('action', 'open'));
$sent($bureau->getCmd('action', 'open'));
check('échec effacé après un ordre réussi', 0, $chambre->infoValue('failed'));
check('synchronisation : volets externes non signalés absents', array(), array_intersect(somfytahoma::sync()['missing'], array('Chambre 2', 'Bureau 2')));
check('inclus dans « Tous les volets »', true, in_array('Chambre 2', names($last)));

$refusal = function (array $_links) use ($chambre) {
  $before = $chambre->getConfiguration('link');
  $chambre->setConfiguration('link', $_links);
  try {
    $chambre->save();
    $message = '';
  } catch (Exception $e) {
    $message = $e->getMessage();
  }
  $chambre->setConfiguration('link', $before);
  return $message;
};
check('liaisons invalides refusées', array('Ouvrir : commande introuvable #[a][b][c]#', 'Ouvrir : choisissez une commande action', 'Régler la position : choisissez une commande action de type curseur', 'Ouvrir : choisissez une commande d\'un autre plugin'), array(
  $refusal(array('open' => '#[a][b][c]#')),
  $refusal(array('open' => '#' . $z['state']->getId() . '#')),
  $refusal(array('set_position' => '#' . $z['up']->getId() . '#')),
  $refusal(array('open' => '#' . $salon->getCmd('action', 'open')->getId() . '#')),
));
check('commande d\'origine supprimée : sauvegarde possible', '', $refusal(array('open' => '#99999#')));
$chambre->save();
$only = somfytahoma::addExternal('Curseur', array('set_position' => '#' . $z['level']->getId() . '#'));
check('ouvrir et fermer par le curseur', array(array(array('level', 99)), array(array('level', 0))), array($sent($only->getCmd('action', 'open')), $sent($only->getCmd('action', 'close'))));
$chambre->preRemove();
check('écoute retirée à la suppression', 0, count(listener::$all));

if (isset($argv[1])) {
  $mixed->setConfiguration('tile', array('layout' => 'windows', 'width' => 380, 'height' => 200));
  // php tests/run.php fichier.html : enregistre des tuiles d'exemple, à ouvrir dans un navigateur
  file_put_contents($argv[1], implode("\n", array_map(function ($_eqLogic) {
    return $_eqLogic->toHtml('dashboard');
  }, array($salon, $cuisine, somfytahoma::byLogicalId(RTS, 'somfytahoma'), somfytahoma::byLogicalId(TERRASSE, 'somfytahoma'), $last))));
  // Le même groupe dans d'autres présentations
  $styles = array(
    array('layout' => 'windows', 'width' => 420, 'height' => 180, 'transparent' => 1, 'hideTitle' => 1, 'hideButtons' => 1, 'hideSlider' => 1, 'hideStatus' => 1, 'frame' => '#8a5a2b', 'sky' => '#22304a', 'click' => 'toggle', 'gap' => 18),
    array('layout' => 'list', 'width' => 300, 'memberButtons' => 1, 'background' => '#24425c', 'text' => '#ffffff', 'button' => '#f4b52e', 'radius' => 18, 'hideSlider' => 1),
    array('layout' => 'windows'),
    array('width' => 150, 'height' => 120, 'hideSlider' => 1, 'hideButtons' => 1, 'hideRefresh' => 1),
    array('width' => 200, 'height' => 130),
    array('layout' => 'windows', 'width' => 420, 'height' => 180),
    array('layout' => 'list', 'width' => 300),
  );
  foreach ($styles as $index => $style) {
    $last->setConfiguration('tile', $style);
    file_put_contents($argv[1], "\n" . str_replace('__1__', "__s{$index}__", $last->toHtml('dashboard')), FILE_APPEND);
  }
  file_put_contents($argv[1], "\n" . $bureau->toHtml('dashboard') . $chambre->toHtml('dashboard') . $mixed->toHtml('dashboard'), FILE_APPEND);
}

echo "\n$count vérifications, $failures échec(s)\n";
exit($failures ? 1 : 0);
