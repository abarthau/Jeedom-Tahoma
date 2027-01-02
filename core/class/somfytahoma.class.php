<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/somfytahomaClient.class.php';
require_once __DIR__ . '/somfytahomaMapper.class.php';

class somfytahoma extends eqLogic {
  /** Champs de configuration chiffrés en base par Jeedom */
  public static $_encryptConfigKey = array('password', 'token');

  /** Jeedom autorise la personnalisation de la tuile */
  public static $_widgetPossibility = array('custom' => true);

  /** Symbole de chaque commande */
  const ICONS = array(
    'open' => 'fa-arrow-up',
    'stop' => 'fa-stop',
    'close' => 'fa-arrow-down',
    'my' => 'fa-wind',
    'set_position' => 'fa-arrows-alt-v',
    'set_position_slow' => 'fa-volume-mute',
    'set_orientation' => 'fa-sliders-h',
    'silent_on' => 'fa-feather',
    'silent_off' => 'fa-tachometer-alt',
    'silent' => 'fa-feather',
    'refresh' => 'fa-sync',
    'position' => 'fa-arrows-alt-v',
    'orientation' => 'fa-sliders-h',
    'opened' => 'fa-door-open',
    'open_count' => 'fa-layer-group',
    'moving' => 'fa-exchange-alt',
    'my_position' => 'fa-star',
    'rssi' => 'fa-signal',
    'battery' => 'fa-battery-three-quarters',
    'available' => 'fa-link',
    'execution' => 'fa-history',
    'failed' => 'fa-exclamation-triangle',
  );

  /** Ces boutons se comprennent sans leur nom ; les autres commandes gardent symbole et nom */
  const ICON_ONLY = array('open', 'stop', 'close', 'my');

  /** Couleurs du volet dans la tuile : libellé, lame, veinage (bois) ou lame, joint entre les lames */
  const COLORS = array(
    'grey' => array('Gris clair', '#e4e9ed', '#e4e9ed', '#9aa7b1'),
    'white' => array('Blanc', '#fafaf8', '#fafaf8', '#c4c9cc'),
    'anthracite' => array('Gris anthracite', '#4a5259', '#4a5259', '#262b30'),
    'brown' => array('Marron', '#6b4a3a', '#6b4a3a', '#3d281e'),
    'wood_light' => array('Bois clair', '#d9ad74', '#c6955a', '#8f6535'),
    'wood_golden' => array('Bois chêne doré', '#b97b3b', '#a0662a', '#663f17'),
    'wood_dark' => array('Bois foncé (noyer)', '#74492b', '#5f3a20', '#371f0f'),
  );

  /** Pendant un mouvement, les événements sont lus à cette cadence (secondes) */
  const FAST_INTERVAL = 2;
  /** Durée maximale de la lecture rapide après une commande (secondes) */
  const FAST_DURATION = 90;
  /** Une fois le mouvement fini, le temps de recevoir les derniers états (secondes) */
  const FAST_TAIL = 6;
  /** Relecture complète de tous les états (secondes) */
  const FULL_REFRESH = 3600;

  /** Options de connexion supplémentaires, utilisées par les tests automatiques */
  public static $_clientOptions = array();

  /** État du démon, conservé d'un cycle à l'autre dans le même processus */
  private static $_daemon = array('next' => 0, 'last' => 0, 'listener' => null, 'failures' => 0, 'lastFull' => 0, 'executions' => array());

  /* ------------------------------ Connexion ------------------------------ */

  public static function getClient() {
    return new somfytahomaClient(self::$_clientOptions + array(
      'mode' => config::byKey('mode', __CLASS__, somfytahomaClient::MODE_CLOUD),
      'username' => trim(config::byKey('username', __CLASS__)),
      'password' => (string) config::byKey('password', __CLASS__),
      'host' => trim(config::byKey('host', __CLASS__)),
      'port' => config::byKey('port', __CLASS__, 8443),
      'pin' => trim(config::byKey('pin', __CLASS__)),
      'token' => trim((string) config::byKey('token', __CLASS__)),
      'verifySsl' => config::byKey('verifySsl', __CLASS__, 1) == 1,
      'caFile' => realpath(__DIR__ . '/../../resources/overkiz-root-ca-2048.crt'),
      'load' => function () {
        $raw = cache::byKey('somfytahoma::session')->getValue('');
        $session = ($raw == '') ? null : json_decode((string) utils::decrypt($raw), true);
        return is_array($session) ? $session : array();
      },
      'save' => function ($_session) {
        cache::set('somfytahoma::session', utils::encrypt(json_encode($_session)));
      },
      'lock' => function ($_callback) {
        $handle = fopen(jeedom::getTmpFolder('somfytahoma') . '/session.lock', 'c');
        if ($handle === false) {
          return $_callback();
        }
        flock($handle, LOCK_EX);
        try {
          return $_callback();
        } finally {
          flock($handle, LOCK_UN);
          fclose($handle);
        }
      },
    ));
  }

  /** @return string raison pour laquelle le plugin ne peut pas démarrer, ou '' */
  public static function configurationProblem() {
    if (config::byKey('mode', __CLASS__, somfytahomaClient::MODE_CLOUD) == somfytahomaClient::MODE_LOCAL) {
      if (trim(config::byKey('host', __CLASS__)) == '' || config::byKey('token', __CLASS__) == '') {
        return __('Renseignez l\'adresse IP et le token de la box', __FILE__);
      }
      if (config::byKey('verifySsl', __CLASS__, 1) == 1 && trim(config::byKey('pin', __CLASS__)) == '') {
        return __('Renseignez le code PIN de la box', __FILE__);
      }
      return '';
    }
    if (trim(config::byKey('username', __CLASS__)) == '' || config::byKey('password', __CLASS__) == '') {
      return __('Renseignez l\'e-mail et le mot de passe du compte Somfy', __FILE__);
    }
    return '';
  }

  // Un changement d'identifiants invalide la session en cours
  public static function postConfig_mode($_value) {
    cache::delete('somfytahoma::session');
  }
  public static function postConfig_username($_value) {
    cache::delete('somfytahoma::session');
  }
  public static function postConfig_password($_value) {
    cache::delete('somfytahoma::session');
  }

  /* -------------------------------- Démon -------------------------------- */

  private static function getDaemonCron() {
    return cron::byClassAndFunction(__CLASS__, 'pull');
  }

  public static function deamon_info() {
    $cron = self::getDaemonCron();
    $problem = self::configurationProblem();
    return array(
      'log' => __CLASS__,
      'state' => (is_object($cron) && $cron->running()) ? 'ok' : 'nok',
      'launchable' => ($problem == '') ? 'ok' : 'nok',
      'launchable_message' => $problem,
    );
  }

  public static function deamon_start() {
    self::deamon_stop();
    $info = self::deamon_info();
    if ($info['launchable'] != 'ok') {
      throw new Exception($info['launchable_message']);
    }
    $cron = self::getDaemonCron();
    if (!is_object($cron)) {
      $cron = new cron();
      $cron->setClass(__CLASS__);
      $cron->setFunction('pull');
    }
    $cron->setEnable(1);
    $cron->setDeamon(1);
    $cron->setDeamonSleepTime(1);
    $cron->setSchedule('* * * * *');
    $cron->setTimeout(1440);
    $cron->save();
    $cron->run();
  }

  public static function deamon_stop() {
    $cron = self::getDaemonCron();
    if (is_object($cron)) {
      $cron->halt();
    }
  }

  /** Cycle du démon, appelé chaque seconde par le moteur de tâches de Jeedom */
  public static function pull() {
    $now = time();
    if ($now < self::$_daemon['next']) {
      $fast = self::$_daemon['failures'] == 0 && cache::byKey('somfytahoma::fastUntil')->getValue(0) > $now;
      if (!$fast || $now < self::$_daemon['last'] + self::FAST_INTERVAL) {
        return;
      }
    }
    self::$_daemon['last'] = $now;
    try {
      $client = self::getClient();
      if (self::$_daemon['listener'] === null) {
        // S'abonner avant de lire les états, pour ne manquer aucun changement
        self::$_daemon['listener'] = $client->registerListener();
        self::$_daemon['lastFull'] = 0;
      }
      if ($now - self::$_daemon['lastFull'] >= self::FULL_REFRESH) {
        self::updateAll($client->getDevices());
        self::$_daemon['lastFull'] = $now;
      }
      self::handleEvents($client->fetchEvents(self::$_daemon['listener']));
      if (self::$_daemon['failures'] > 0) {
        log::add(__CLASS__, 'info', __('Connexion rétablie', __FILE__));
      }
      self::$_daemon['failures'] = 0;
      self::$_daemon['next'] = $now + self::idleInterval();
      cache::set('somfytahoma::lastSuccess', $now);
      cache::set('somfytahoma::lastError', '');
    } catch (somfytahomaException $e) {
      self::handleDaemonError($e, $now);
    }
  }

  public static function idleInterval() {
    if (config::byKey('mode', __CLASS__, somfytahomaClient::MODE_CLOUD) == somfytahomaClient::MODE_LOCAL) {
      return self::FAST_INTERVAL;
    }
    return max(10, min(300, (int) config::byKey('interval', __CLASS__, 30)));
  }

  private static function handleDaemonError(somfytahomaException $_e, $_now) {
    if ($_e->getKind() == somfytahomaException::LISTENER) {
      log::add(__CLASS__, 'debug', __('Abonnement aux événements expiré, renouvellement', __FILE__));
      self::$_daemon['listener'] = null;
      self::$_daemon['next'] = $_now + 5;
      return;
    }
    self::$_daemon['failures']++;
    if ($_e->getKind() == somfytahomaException::AUTH) {
      // Insister avec de mauvais identifiants ferait bloquer le compte
      $delay = 3600;
    } else {
      $delay = min(900, 30 * pow(2, min(5, self::$_daemon['failures'] - 1)));
    }
    self::$_daemon['next'] = $_now + $delay;
    cache::set('somfytahoma::lastError', $_e->getMessage());
    // Une coupure brève n'est pas une erreur : on ne notifie qu'à partir du troisième échec
    $level = ($_e->getKind() == somfytahomaException::AUTH || self::$_daemon['failures'] == 3) ? 'error' : 'warning';
    log::add(__CLASS__, $level, $_e->getMessage() . ' - ' . __('nouvel essai dans', __FILE__) . ' ' . $delay . ' s');
  }

  public static function handleEvents(array $_events) {
    $changed = false;
    foreach ($_events as $event) {
      $name = isset($event['name']) ? $event['name'] : '';
      log::add(__CLASS__, 'debug', 'Evénement ' . $name . ' ' . json_encode($event));
      switch ($name) {
        case 'DeviceStateChangedEvent':
          $eqLogic = self::byDeviceUrl($event);
          if (is_object($eqLogic) && isset($event['deviceStates'])) {
            $eqLogic->applyStates($event['deviceStates']);
            $changed = true;
          }
          break;
        case 'DeviceAvailableEvent':
        case 'DeviceUnavailableEvent':
          $eqLogic = self::byDeviceUrl($event);
          if (is_object($eqLogic)) {
            $eqLogic->checkAndUpdateCmd('available', $name == 'DeviceAvailableEvent' ? 1 : 0);
            $changed = true;
          }
          break;
        case 'ExecutionRegisteredEvent':
          self::rememberExecution($event);
          break;
        case 'ExecutionStateChangedEvent':
          self::handleExecutionState($event);
          $changed = true;
          break;
        case 'GatewayDownEvent':
          log::add(__CLASS__, 'warning', __('La box Somfy ne répond plus', __FILE__));
          break;
        case 'GatewayAliveEvent':
          log::add(__CLASS__, 'info', __('La box Somfy est de nouveau en ligne', __FILE__));
          break;
        case 'DeviceCreatedEvent':
        case 'DeviceRemovedEvent':
          log::add(__CLASS__, 'info', __('La liste des équipements Somfy a changé : lancez une synchronisation', __FILE__));
          break;
      }
    }
    if ($changed) {
      self::refreshGroups();
    }
  }

  private static function byDeviceUrl(array $_event) {
    return isset($_event['deviceURL']) ? self::byLogicalId($_event['deviceURL'], __CLASS__) : null;
  }

  /** Retient les volets concernés par une exécution, y compris lancée depuis l'application Somfy */
  private static function rememberExecution(array $_event) {
    if (empty($_event['execId']) || empty($_event['actions'])) {
      return;
    }
    $urls = array();
    foreach ($_event['actions'] as $action) {
      if (isset($action['deviceURL'])) {
        $urls[] = $action['deviceURL'];
      }
    }
    self::$_daemon['executions'][$_event['execId']] = $urls;
    // Garde-fou : une exécution dont la fin n'arrive jamais ne doit pas s'accumuler
    self::$_daemon['executions'] = array_slice(self::$_daemon['executions'], -50, null, true);
    self::startFastPolling();
  }

  private static function handleExecutionState(array $_event) {
    $execId = isset($_event['execId']) ? $_event['execId'] : '';
    $state = isset($_event['newState']) ? $_event['newState'] : '';
    $urls = isset(self::$_daemon['executions'][$execId]) ? self::$_daemon['executions'][$execId] : array();
    $finished = ($state == 'COMPLETED' || $state == 'FAILED');
    foreach (somfytahomaMapper::executionResults($_event, $urls) as $url => $failure) {
      $eqLogic = self::byLogicalId($url, __CLASS__);
      if (!is_object($eqLogic)) {
        continue;
      }
      if (!$finished) {
        $eqLogic->checkAndUpdateCmd('execution', self::runningLabel());
      } elseif ($failure == '') {
        $eqLogic->checkAndUpdateCmd('execution', __('Terminé', __FILE__));
        $eqLogic->checkAndUpdateCmd('failed', 0);
      } elseif (in_array($failure, somfytahomaMapper::CANCELLED)) {
        $eqLogic->checkAndUpdateCmd('execution', __('Interrompu', __FILE__));
      } else {
        $eqLogic->markFailed(somfytahomaMapper::failureLabel($failure));
        $eqLogic->alertFailure(somfytahomaMapper::failureLabel($failure));
      }
    }
    if ($finished) {
      unset(self::$_daemon['executions'][$execId]);
      if (!self::$_daemon['executions']) {
        self::stopFastPolling();
      }
    }
  }

  public static function runningLabel() {
    return __('En cours', __FILE__);
  }

  /**
   * Plus rien ne bouge : inutile d'interroger Somfy toutes les 2 secondes.
   * Si une nouvelle commande part au même moment, son événement relance la lecture rapide.
   */
  private static function stopFastPolling() {
    if (cache::byKey('somfytahoma::fastUntil')->getValue(0) > time() + self::FAST_TAIL) {
      cache::set('somfytahoma::fastUntil', time() + self::FAST_TAIL, self::FAST_TAIL);
    }
  }

  public static function startFastPolling() {
    cache::set('somfytahoma::fastUntil', time() + self::FAST_DURATION, self::FAST_DURATION);
  }

  private static function updateAll(array $_devices) {
    foreach ($_devices as $device) {
      if (!somfytahomaMapper::isSupported($device)) {
        continue;
      }
      $eqLogic = self::byLogicalId($device['deviceURL'], __CLASS__);
      if (is_object($eqLogic)) {
        $eqLogic->applyDevice($device);
      }
    }
    self::refreshGroups();
  }

  /* --------------------------- Synchronisation --------------------------- */

  /**
   * Crée ou met à jour les équipements à partir de la box.
   * Ne supprime jamais un équipement : les absents sont seulement signalés.
   */
  public static function sync() {
    $setup = self::getClient()->getSetup();
    $devices = isset($setup['devices']) ? $setup['devices'] : array();
    $result = array('created' => array(), 'updated' => array(), 'missing' => array(), 'ignored' => array());
    $seen = array();
    foreach ($devices as $device) {
      $label = !empty($device['label']) ? $device['label'] : (isset($device['deviceURL']) ? $device['deviceURL'] : '?');
      if (!somfytahomaMapper::isSupported($device)) {
        $result['ignored'][] = $label . ' (' . somfytahomaMapper::uiClass($device) . ')';
        continue;
      }
      $url = $device['deviceURL'];
      $seen[$url] = true;
      $eqLogic = self::byLogicalId($url, __CLASS__);
      $isNew = !is_object($eqLogic);
      if ($isNew) {
        $eqLogic = new somfytahoma();
        $eqLogic->setEqType_name(__CLASS__);
        $eqLogic->setLogicalId($url);
        $eqLogic->setName(self::freeName($label));
        $eqLogic->setIsEnable(1);
        $eqLogic->setIsVisible(1);
        $eqLogic->setCategory('opening', 1);
      }
      $eqLogic->setConfiguration('uiClass', somfytahomaMapper::uiClass($device));
      $eqLogic->setConfiguration('controllableName', isset($device['controllableName']) ? $device['controllableName'] : '');
      $aliases = array_keys(somfytahomaMapper::aliases($device));
      $eqLogic->setConfiguration('aliases', $aliases ? implode(', ', $aliases) : __('Aucune', __FILE__));
      $eqLogic->setConfiguration('protocol', strtoupper((string) strtok($url, ':')));
      $eqLogic->save();
      $eqLogic->createCommands($device);
      $eqLogic->applyDevice($device);
      $result[$isNew ? 'created' : 'updated'][] = $eqLogic->getName();
    }
    foreach (self::byType(__CLASS__) as $eqLogic) {
      if ($eqLogic->isGroup() || $eqLogic->isExternal()) {
        continue;
      }
      if (!isset($seen[$eqLogic->getLogicalId()])) {
        $result['missing'][] = $eqLogic->getName();
        $eqLogic->checkAndUpdateCmd('available', 0);
      }
    }
    self::ensureAllGroup();
    self::refreshGroups();
    log::add(__CLASS__, 'info', __('Synchronisation', __FILE__) . ' : ' . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $result;
  }

  /** Jeedom refuse deux équipements de même nom dans le même objet (ici : sans objet) */
  private static function freeName($_label) {
    $used = array();
    foreach (eqLogic::all() as $eqLogic) {
      if ($eqLogic->getObject_id() == '') {
        $used[mb_strtolower($eqLogic->getName())] = true;
      }
    }
    $probe = new somfytahoma();
    $base = $probe->setName($_label)->getName();
    if ($base == '') {
      $base = 'Volet Somfy';
    }
    $name = $base;
    for ($i = 2; isset($used[mb_strtolower($name)]); $i++) {
      $name = $base . ' ' . $i;
    }
    return $name;
  }

  /* -------------------------------- Groupes ------------------------------- */

  public function isGroup() {
    return $this->getConfiguration('type') == 'group';
  }

  /** Crée une seule fois « Tous les volets ». S'il est supprimé, il n'est pas recréé. */
  public static function ensureAllGroup() {
    if (config::byKey('allGroupCreated', __CLASS__, 0) == 1) {
      return;
    }
    $shutters = 0;
    foreach (self::byType(__CLASS__) as $eqLogic) {
      if ($eqLogic->isShutter()) {
        $shutters++;
      }
    }
    if ($shutters < 2) {
      return;
    }
    $group = new somfytahoma();
    $group->setEqType_name(__CLASS__);
    $group->setName(self::freeName(__('Tous les volets', __FILE__)));
    $group->setConfiguration('allShutters', 1);
    $group->setIsEnable(1);
    $group->setIsVisible(1);
    $group->save();
    config::save('allGroupCreated', 1, __CLASS__);
  }

  public function isShutter() {
    return !$this->isGroup() && in_array($this->getConfiguration('uiClass'), somfytahomaMapper::SHUTTERS);
  }

  /** @return somfytahoma[] équipements actifs du groupe */
  public function getMembers() {
    $all = $this->getConfiguration('allShutters') == 1;
    $selection = $this->getConfiguration('member');
    $members = array();
    foreach (self::byType(__CLASS__, true) as $eqLogic) {
      if ($eqLogic->isGroup()) {
        continue;
      }
      $id = $eqLogic->getId();
      if ($all ? $eqLogic->isShutter() : (is_array($selection) && !empty($selection[$id]))) {
        $members[] = $eqLogic;
      }
    }
    // Ordre choisi dans la page du groupe (celui de la façade, par exemple), puis ordre alphabétique
    $order = $this->getConfiguration('memberOrder');
    $rank = function ($_member) use ($order) {
      $id = $_member->getId();
      return (is_array($order) && isset($order[$id]) && is_numeric($order[$id])) ? (int) $order[$id] : PHP_INT_MAX;
    };
    usort($members, function ($_a, $_b) use ($rank) {
      return ($rank($_a) <=> $rank($_b)) ?: strnatcasecmp($_a->getName(), $_b->getName());
    });
    return $members;
  }

  public static function refreshGroups() {
    foreach (self::byType(__CLASS__, true) as $eqLogic) {
      if ($eqLogic->isGroup()) {
        $eqLogic->refreshGroup();
      }
    }
  }

  public function refreshGroup() {
    $members = $this->getMembers();
    $positions = array();
    $states = array();
    $failed = 0;
    $available = 1;
    $silent = array();
    foreach ($members as $member) {
      if (is_object($member->getCmd('action', 'silent_on'))) {
        $silent[] = $member->infoValue('silent') == 1 ? 1 : 0;
      }
      $position = $member->infoValue('position');
      $opened = $member->infoValue('opened');
      if (is_numeric($position)) {
        $positions[] = $position;
      }
      if (is_numeric($opened)) {
        $states[] = ($opened == 1) ? 1 : 0;
      } elseif (is_numeric($position)) {
        $states[] = ($position > 0) ? 1 : 0;
      }
      if ($member->infoValue('failed') == 1) {
        $failed = 1;
      }
      if ($member->infoValue('available') === 0 || $member->infoValue('available') === '0') {
        $available = 0;
      }
    }
    // Des volets RTS seuls ne donnent aucun état : on ne prétend pas connaître leur position
    if ($positions) {
      $this->checkAndUpdateCmd('position', (int) round(array_sum($positions) / count($positions)));
    }
    if ($states) {
      $this->checkAndUpdateCmd('open_count', array_sum($states));
      $this->checkAndUpdateCmd('opened', array_sum($states) > 0 ? 1 : 0);
    }
    if ($silent) {
      $this->createSilentCommands();
      $this->checkAndUpdateCmd('silent', min($silent));
    }
    $this->checkAndUpdateCmd('failed', $failed);
    $this->checkAndUpdateCmd('available', $available);
  }

  public function infoValue($_logicalId) {
    if (!$this->isActiveCmd($_logicalId)) {
      return null;
    }
    $cmd = $this->getCmd('info', $_logicalId);
    return is_object($cmd) ? $cmd->execCmd() : null;
  }

  private function createGroupCommands() {
    $order = 0;
    $range = array('unit' => '%', 'range' => true);
    $this->ensureCmd('position', __('Position moyenne', __FILE__), 'info', 'numeric', $order++, $range + array('generic' => 'FLAP_STATE', 'widget' => 'core::shutter'));
    $this->ensureCmd('opened', __('Au moins un ouvert', __FILE__), 'info', 'binary', $order++, array('visible' => false));
    $this->ensureCmd('open_count', __('Nombre d\'ouverts', __FILE__), 'info', 'numeric', $order++, array('visible' => false));
    $this->ensureCmd('open', __('Ouvrir', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_UP'));
    $this->ensureCmd('stop', __('Stop', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_STOP'));
    $this->ensureCmd('close', __('Fermer', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_DOWN'));
    $this->ensureCmd('my', __('Position favorite (My)', __FILE__), 'action', 'other', $order++, array());
    $this->ensureCmd('set_position', __('Régler la position', __FILE__), 'action', 'slider', $order++, $range + array('generic' => 'FLAP_SLIDER', 'link' => 'position'));
    $this->ensureCmd('available', __('Tous disponibles', __FILE__), 'info', 'binary', $order++, array('visible' => false));
    $this->ensureCmd('failed', __('En échec', __FILE__), 'info', 'binary', $order++, array('visible' => false));
  }

  /** Image de l'équipement selon son type. Celle choisie dans Jeedom passe avant. */
  public function getImage() {
    $custom = method_exists($this, 'getCustomImage') ? $this->getCustomImage() : null;
    if ($custom !== null) {
      return $custom;
    }
    $type = $this->getConfiguration('uiClass');
    if ($this->isGroup()) {
      $image = 'groupe';
    } else {
      $image = isset(somfytahomaMapper::IMAGES[$type]) ? somfytahomaMapper::IMAGES[$type] : 'volet';
    }
    return 'plugins/somfytahoma/core/img/' . $image . '.svg';
  }

  /* ---------------------------- Volets externes ---------------------------- */

  /**
   * Un volet externe relaie les commandes d'un volet d'un autre plugin.
   * Chaque liaison : type attendu, puis types génériques Jeedom reconnus.
   */
  const LINKS = array(
    'open' => array('action', array('FLAP_UP', 'FLAP_BSO_UP')),
    'stop' => array('action', array('FLAP_STOP')),
    'close' => array('action', array('FLAP_DOWN', 'FLAP_BSO_DOWN')),
    'my' => array('action', array()),
    'set_position' => array('action', array('FLAP_SLIDER')),
    'position' => array('info', array('FLAP_STATE', 'FLAP_BSO_STATE')),
  );

  public static function linkLabels() {
    return array(
      'open' => __('Ouvrir', __FILE__),
      'stop' => __('Stop', __FILE__),
      'close' => __('Fermer', __FILE__),
      'my' => __('Position favorite', __FILE__),
      'set_position' => __('Régler la position', __FILE__),
      'position' => __('Position ou état', __FILE__),
    );
  }

  public function isExternal() {
    return $this->getConfiguration('type') == 'external';
  }

  /** @return string identifiant de la commande liée, ou '' */
  private function linkId($_link) {
    $links = $this->getConfiguration('link');
    $value = (is_array($links) && isset($links[$_link])) ? trim((string) $links[$_link]) : '';
    return preg_match('/^#?(\d+)#?$/', $value, $match) ? $match[1] : '';
  }

  /** @return cmd|null */
  private function linkedCmd($_link) {
    $id = $this->linkId($_link);
    $cmd = $id == '' ? null : cmd::byId($id);
    return is_object($cmd) ? $cmd : null;
  }

  /** La position est-elle déduite du dernier ordre, faute de retour d'état ? */
  private function isEstimated() {
    return $this->isExternal() && $this->getConfiguration('estimate') == 1 && $this->linkId('position') == '';
  }

  /** @return int|null position d'aération choisie pour le bouton vent, si le volet sait régler sa position */
  private function ventPosition() {
    $value = $this->getConfiguration('ventPosition');
    if ($this->isGroup() || !is_numeric($value)) {
      return null;
    }
    $adjustable = $this->isExternal() ? $this->linkId('set_position') != '' : is_object($this->getCmd('action', 'set_position'));
    return $adjustable ? (int) round(max(0, min(100, $value))) : null;
  }

  /** Une commande dont la liaison a été retirée reste dans Jeedom, mais ne sert plus */
  private function isActiveCmd($_logicalId) {
    if ($_logicalId == 'my' && $this->ventPosition() !== null) {
      return true;
    }
    if (!$this->isExternal()) {
      if ($_logicalId == 'my' && !$this->isGroup()) {
        $cmd = $this->getCmd('action', 'my');
        return is_object($cmd) && $cmd->getConfiguration('somfyCommand') != '';
      }
      return true;
    }
    switch ($_logicalId) {
      case 'open':
      case 'close':
        // À défaut, le réglage de position sait aussi ouvrir et fermer
        return $this->linkId($_logicalId) != '' || $this->linkId('set_position') != '';
      case 'stop':
      case 'my':
      case 'set_position':
        return $this->linkId($_logicalId) != '';
      case 'position':
        if ($this->isEstimated()) {
          return true;
        }
        $source = $this->linkedCmd('position');
        return $source !== null && $source->getSubType() != 'binary';
      case 'opened':
        return $this->linkId('position') != '' || $this->isEstimated();
    }
    return true;
  }

  /** Volets des autres plugins, reconnus par leurs types génériques Jeedom */
  public static function findExternal() {
    $used = array();
    foreach (self::byType(__CLASS__) as $eqLogic) {
      if ($eqLogic->isExternal()) {
        foreach (array_keys(self::LINKS) as $link) {
          $used[$eqLogic->linkId($link)] = true;
        }
      }
    }
    $found = array();
    foreach (self::LINKS as $link => $definition) {
      foreach ($definition[1] as $generic) {
        $cmds = cmd::byGenericType($generic);
        foreach (is_array($cmds) ? $cmds : array() as $cmd) {
          $eqLogic = $cmd->getEqLogic();
          if (!is_object($eqLogic) || $eqLogic->getEqType_name() == __CLASS__ || $cmd->getType() != $definition[0]) {
            continue;
          }
          $id = $eqLogic->getId();
          if (!isset($found[$id])) {
            $found[$id] = array('eqLogic' => $eqLogic, 'links' => array(), 'used' => false);
          }
          if (!isset($found[$id]['links'][$link])) {
            $found[$id]['links'][$link] = '#' . $cmd->getId() . '#';
            $found[$id]['used'] = $found[$id]['used'] || isset($used[$cmd->getId()]);
          }
        }
      }
    }
    // Un état seul (une porte de garage, par exemple) ne se commande pas
    return array_filter($found, function ($_shutter) {
      return array_intersect(array('open', 'close', 'set_position'), array_keys($_shutter['links'])) != array();
    });
  }

  /** @return somfytahoma nouveau volet externe, déjà enregistré */
  public static function addExternal($_name, array $_links = array()) {
    if (trim((string) $_name) == '') {
      throw new Exception(__('Donnez un nom au volet', __FILE__));
    }
    $eqLogic = new somfytahoma();
    $eqLogic->setEqType_name(__CLASS__);
    $eqLogic->setLogicalId('external::' . uniqid());
    $eqLogic->setName(self::freeName($_name));
    $eqLogic->setConfiguration('type', 'external');
    $eqLogic->setConfiguration('externalType', 'RollerShutter');
    $eqLogic->setConfiguration('link', $_links);
    $eqLogic->setCategory('opening', 1);
    $eqLogic->setIsEnable(1);
    $eqLogic->setIsVisible(1);
    $eqLogic->save();
    return $eqLogic;
  }

  public function preSave() {
    if (!$this->isExternal()) {
      return;
    }
    $type = $this->getConfiguration('externalType');
    $this->setConfiguration('uiClass', isset(somfytahomaMapper::SUPPORTED[$type]) ? $type : 'RollerShutter');
    $this->setConfiguration('protocol', __('Externe', __FILE__));
    $links = $this->getConfiguration('link');
    $labels = self::linkLabels();
    foreach (self::LINKS as $link => $definition) {
      $value = (is_array($links) && isset($links[$link])) ? trim((string) $links[$link]) : '';
      if ($value == '') {
        continue;
      }
      if ($this->linkId($link) == '') {
        throw new Exception($labels[$link] . ' : ' . __('commande introuvable', __FILE__) . ' ' . $value);
      }
      $cmd = $this->linkedCmd($link);
      if ($cmd === null) {
        // Commande supprimée depuis : ne pas bloquer la sauvegarde des autres réglages
        continue;
      }
      if ($cmd->getType() != $definition[0] || ($link == 'set_position' && $cmd->getSubType() != 'slider')) {
        throw new Exception($labels[$link] . ' : ' . ($link == 'set_position'
          ? __('choisissez une commande action de type curseur', __FILE__)
          : ($definition[0] == 'info' ? __('choisissez une commande info', __FILE__) : __('choisissez une commande action', __FILE__))));
      }
      $source = $cmd->getEqLogic();
      if (is_object($source) && $source->getEqType_name() == __CLASS__) {
        throw new Exception($labels[$link] . ' : ' . __('choisissez une commande d\'un autre plugin', __FILE__));
      }
    }
  }

  private function createExternalCommands() {
    $order = 0;
    $isAwning = $this->getConfiguration('uiClass') == 'Awning';
    $range = array('unit' => '%', 'range' => true);
    $definitions = array(
      'position' => array(__('Position', __FILE__), 'info', 'numeric', $range + array('generic' => 'FLAP_STATE', 'widget' => 'core::shutter')),
      'opened' => array($isAwning ? __('Déployé', __FILE__) : __('Ouvert', __FILE__), 'info', 'binary', array('visible' => false)),
      'open' => array($isAwning ? __('Déployer', __FILE__) : __('Ouvrir', __FILE__), 'action', 'other', array('generic' => 'FLAP_UP')),
      'stop' => array(__('Stop', __FILE__), 'action', 'other', array('generic' => 'FLAP_STOP')),
      'close' => array($isAwning ? __('Rentrer', __FILE__) : __('Fermer', __FILE__), 'action', 'other', array('generic' => 'FLAP_DOWN')),
      'my' => array(__('Position favorite (My)', __FILE__), 'action', 'other', array()),
      'set_position' => array(__('Régler la position', __FILE__), 'action', 'slider', $range + array('generic' => 'FLAP_SLIDER', 'link' => 'position')),
    );
    foreach ($definitions as $logicalId => $definition) {
      if ($this->isActiveCmd($logicalId)) {
        $this->ensureCmd($logicalId, $definition[0], $definition[1], $definition[2], $order, $definition[3]);
      }
      $order++;
    }
    $this->ensureCmd('execution', __('Dernière exécution', __FILE__), 'info', 'string', $order, array('visible' => false));
    $this->createFailedCmd();
  }

  /** Jeedom prévient le plugin à chaque changement de la position d'origine */
  private function updateListener() {
    $option = array('eqLogic_id' => (int) $this->getId());
    $listener = listener::byClassAndFunction(__CLASS__, 'externalEvent', $option);
    $source = $this->getIsEnable() == 1 ? $this->linkedCmd('position') : null;
    if ($source === null) {
      if (is_object($listener)) {
        $listener->remove();
      }
      return;
    }
    if (!is_object($listener)) {
      $listener = new listener();
      $listener->setClass(__CLASS__);
      $listener->setFunction('externalEvent');
      $listener->setOption($option);
    }
    $listener->emptyEvent();
    $listener->addEvent($source->getId());
    $listener->save();
  }

  /** Appelée par Jeedom, voir updateListener */
  public static function externalEvent($_option) {
    $eqLogic = self::byId($_option['eqLogic_id']);
    if (!is_object($eqLogic) || !$eqLogic->isExternal() || $eqLogic->getIsEnable() != 1) {
      return;
    }
    $eqLogic->applyExternalValue($_option['value']);
    self::refreshGroups();
  }

  private function refreshExternal() {
    $source = $this->linkedCmd('position');
    if ($source !== null) {
      $this->applyExternalValue($source->execCmd());
    }
  }

  private function applyExternalValue($_value) {
    $source = $this->linkedCmd('position');
    if ($source === null || !is_numeric($_value)) {
      return;
    }
    $invert = $this->getConfiguration('invert') == 1;
    if ($source->getSubType() == 'binary') {
      $this->checkAndUpdateCmd('opened', (($_value != 0) xor $invert) ? 1 : 0);
      return;
    }
    list($min, $max) = self::cmdRange($source);
    $percent = max(0, min(100, ($_value - $min) * 100 / ($max - $min)));
    // Les volets Z-Wave s'arrêtent à 99
    $percent = $percent >= 99 ? 100 : (int) round($percent);
    $this->applyPosition($invert ? 100 - $percent : $percent);
  }

  private function applyPosition($_percent) {
    $this->checkAndUpdateCmd('position', $_percent);
    $this->checkAndUpdateCmd('opened', $_percent > 0 ? 1 : 0);
  }

  private static function cmdRange($_cmd) {
    $min = $_cmd->getConfiguration('minValue');
    $max = $_cmd->getConfiguration('maxValue');
    $min = is_numeric($min) ? (float) $min : 0;
    $max = is_numeric($max) ? (float) $max : 100;
    return $max > $min ? array($min, $max) : array(0, 100);
  }

  /**
   * Prépare l'ordre à relayer.
   * @return array|null cmd, options et position visée (null si inconnue) ; null si l'action n'est pas prise en charge
   */
  private function prepareExternal($_logicalId, $_slider) {
    if ($_logicalId == 'my' && $this->ventPosition() !== null) {
      return $this->prepareExternal('set_position', $this->ventPosition());
    }
    $targets = array('open' => 100, 'close' => 0);
    $percent = $_logicalId == 'set_position' ? max(0, min(100, $_slider)) : (isset($targets[$_logicalId]) ? $targets[$_logicalId] : null);
    $cmd = $this->linkedCmd($_logicalId);
    if ($_logicalId != 'set_position' && $cmd !== null) {
      return array('cmd' => $cmd, 'options' => null, 'percent' => $percent);
    }
    if ($percent === null) {
      return null;
    }
    $cmd = $this->linkedCmd('set_position');
    if ($cmd !== null) {
      list($min, $max) = self::cmdRange($cmd);
      $value = $this->getConfiguration('invert') == 1 ? 100 - $percent : $percent;
      return array('cmd' => $cmd, 'options' => array('slider' => (int) round($min + $value * ($max - $min) / 100)), 'percent' => $percent);
    }
    // Sans réglage de position, 0 % et 100 % restent possibles
    if ($_logicalId == 'set_position' && ($percent <= 0 || $percent >= 100)) {
      return $this->prepareExternal($percent <= 0 ? 'close' : 'open', null);
    }
    return null;
  }

  /** @return string raison de l'échec, ou '' */
  private function sendExternal(array $_order) {
    try {
      $_order['cmd']->execCmd($_order['options']);
    } catch (Throwable $e) {
      $this->markFailed($e->getMessage());
      $this->alertFailure($e->getMessage());
      return $e->getMessage() != '' ? $e->getMessage() : get_class($e);
    }
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' -> ' . $_order['cmd']->getHumanName() . ' ' . json_encode($_order['options']));
    $this->checkAndUpdateCmd('execution', __('Ordre transmis', __FILE__));
    $this->checkAndUpdateCmd('failed', 0);
    if ($this->isEstimated() && $_order['percent'] !== null) {
      $this->applyPosition((int) round($_order['percent']));
    }
    return '';
  }

  public function preRemove() {
    if ($this->isExternal()) {
      $listener = listener::byClassAndFunction(__CLASS__, 'externalEvent', array('eqLogic_id' => (int) $this->getId()));
      if (is_object($listener)) {
        $listener->remove();
      }
    }
  }

  /* ----------------------------- Enregistrement ---------------------------- */

  // Le bouton « Ajouter un groupe » crée un équipement sans identifiant Somfy
  public function preInsert() {
    if ($this->getLogicalId() == '') {
      $this->setLogicalId('group::' . uniqid());
      $this->setConfiguration('type', 'group');
      $this->setCategory('opening', 1);
      $this->setIsEnable(1);
      $this->setIsVisible(1);
    }
  }

  public function postInsert() {
    if ($this->isGroup()) {
      $this->createGroupCommands();
    }
  }

  public function postSave() {
    if ($this->isGroup()) {
      $this->refreshGroup();
    } elseif ($this->isExternal()) {
      $this->createExternalCommands();
      $this->updateListener();
      $this->refreshExternal();
      self::refreshGroups();
    } elseif ($this->ventPosition() !== null) {
      $this->ensureCmd('my', __('Position favorite (My)', __FILE__), 'action', 'other', (int) $this->getCmd('action', 'set_position')->getOrder(), array());
    }
    // La couleur a pu changer : les tableaux de bord ouverts redessinent la tuile
    $this->refreshWidget();
  }

  /** Mise à niveau des équipements créés par une version précédente du plugin */
  public static function upgrade() {
    foreach (self::byType(__CLASS__) as $eqLogic) {
      if ($eqLogic->isGroup()) {
        $eqLogic->createGroupCommands();
      } else {
        $eqLogic->createFailedCmd();
      }
      $eqLogic->showMyCmd();
    }
    self::ensureAllGroup();
    self::addMissingIcons();
    self::refreshGroups();
  }

  /**
   * Jusqu'à la 1.4.0, la position favorite portait une étoile, peu parlante : elle prend le symbole vent et s'affiche.
   * L'étoile disparaît au passage, donc une commande masquée ensuite le reste. Un symbole personnel n'est pas touché.
   */
  private function showMyCmd() {
    $cmd = $this->getCmd('action', 'my');
    if (is_object($cmd) && $cmd->getDisplay('icon') == '<i class="fas fa-star"></i>') {
      $cmd->setDisplay('icon', '<i class="fas ' . self::ICONS['my'] . '"></i>');
      $cmd->setIsVisible(1);
      $cmd->save();
    }
  }

  /* ----------------------------- Commandes Somfy --------------------------- */

  /**
   * Prépare l'ordre Somfy de cet équipement pour une action Jeedom.
   * @return array|null null si le moteur n'accepte pas cette action
   */
  private function prepareCommand($_logicalId, $_slider) {
    if ($_logicalId == 'my' && $this->ventPosition() !== null) {
      return $this->prepareCommand('set_position', $this->ventPosition());
    }
    $cmd = $this->getCmd('action', $_logicalId);
    if (is_object($cmd) && $cmd->getConfiguration('somfyCommand') == 'goToAlias') {
      return array('name' => 'goToAlias', 'parameters' => array((string) $cmd->getConfiguration('somfyAlias')));
    }
    if (is_object($cmd) && $cmd->getConfiguration('somfyCommand') != '') {
      return somfytahomaMapper::buildCommand($_logicalId, $cmd->getConfiguration('somfyCommand'), $_slider);
    }
    // Dans un groupe, un volet sans réglage de position (RTS) suit au moins 0 % et 100 %
    if ($_logicalId == 'set_position' && is_numeric($_slider) && ($_slider <= 0 || $_slider >= 100)) {
      return $this->prepareCommand($_slider <= 0 ? 'close' : 'open', null);
    }
    return null;
  }

  /** Exécute une action sur le volet, ou en un seul ordre sur tous les volets du groupe */
  public function sendAction($_logicalId, $_slider = null) {
    if ($_logicalId == 'set_position' && !is_numeric($_slider)) {
      throw new InvalidArgumentException(__('Valeur de position manquante ou invalide', __FILE__));
    }
    $targets = $this->isGroup() ? $this->getMembers() : array($this);
    $commands = array();
    $concerned = array();
    $external = array();
    foreach ($targets as $target) {
      if ($target->isExternal()) {
        $order = $target->prepareExternal($_logicalId, $_slider);
        if ($order !== null) {
          $external[] = array($target, $order);
        } else {
          log::add(__CLASS__, 'debug', $target->getHumanName() . ' : ' . $_logicalId . ' ' . __('non pris en charge, ignoré', __FILE__));
        }
        continue;
      }
      $command = $target->prepareCommand($_logicalId, $_slider);
      if ($command === null) {
        log::add(__CLASS__, 'debug', $target->getHumanName() . ' : ' . $_logicalId . ' ' . __('non pris en charge, ignoré', __FILE__));
        continue;
      }
      $commands[$target->getLogicalId()] = $command;
      $concerned[] = $target;
    }
    if (!$commands && !$external) {
      throw new Exception($this->isGroup()
        ? __('Aucun volet du groupe n\'accepte cette commande :', __FILE__) . ' ' . $this->getHumanName()
        : ($this->isExternal() ? __('Aucune commande liée pour cette action :', __FILE__) : __('Commande inconnue, relancez une synchronisation :', __FILE__)) . ' ' . $this->getHumanName());
    }
    // Les autres marques d'abord : une panne de Somfy ne doit pas les retenir, et inversement
    $errors = array();
    foreach ($external as $item) {
      $error = $item[0]->sendExternal($item[1]);
      if ($error != '') {
        $errors[] = $item[0]->getHumanName() . ' : ' . $error;
      }
    }
    if ($external) {
      self::refreshGroups();
    }
    if ($commands) {
      $this->sendSomfy($commands, $concerned);
      if ($_logicalId == 'silent_on' || $_logicalId == 'silent_off') {
        // Certains volets n'annoncent jamais cette option : l'ordre accepté fait foi, un état reçu le corrigera
        foreach ($concerned as $target) {
          $target->checkAndUpdateCmd('silent', $_logicalId == 'silent_on' ? 1 : 0);
        }
        self::refreshGroups();
      }
    }
    if ($errors) {
      throw new Exception(implode(' ; ', $errors));
    }
  }

  /** Envoie un seul ordre Somfy pour tous les volets concernés */
  private function sendSomfy(array $commands, array $concerned) {
    $label = 'Jeedom - ' . $this->getName();
    $client = self::getClient();
    try {
      try {
        $execId = $client->execute($commands, $label);
      } catch (somfytahomaException $e) {
        // File pleine : la box n'a rien exécuté, un second essai est sans risque
        if ($e->getKind() != somfytahomaException::QUEUE) {
          throw $e;
        }
        sleep(3);
        $execId = $client->execute($commands, $label);
      }
    } catch (somfytahomaException $e) {
      foreach ($concerned as $target) {
        $target->markFailed($e->getMessage());
      }
      self::refreshGroups();
      $this->alertFailure($e->getMessage());
      throw $e;
    }
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' -> ' . json_encode($commands) . ' (' . $execId . ')');
    self::startFastPolling();
  }

  public function markFailed($_reason) {
    $this->checkAndUpdateCmd('execution', __('Échec', __FILE__) . ' : ' . $_reason);
    $this->checkAndUpdateCmd('failed', 1);
  }

  /** Message dans le centre de messages de Jeedom. Un seul par équipement : le plus récent. */
  public function alertFailure($_reason) {
    log::add(__CLASS__, 'warning', $this->getHumanName() . ' : ' . $_reason);
    if (config::byKey('alertFailure', __CLASS__, 1) != 1) {
      return;
    }
    $key = 'failure::' . $this->getId();
    message::removeAll(__CLASS__, $key);
    message::add(__CLASS__, $this->getHumanName() . ' : ' . __('la commande a échoué', __FILE__) . ' (' . $_reason . ')', '', $key);
  }

  /* ------------------------------ Équipement ------------------------------ */

  private function createFailedCmd() {
    if (!is_object($this->getCmd('info', 'failed'))) {
      $this->ensureCmd('failed', __('En échec', __FILE__), 'info', 'binary', 50, array('visible' => false));
      $this->checkAndUpdateCmd('failed', 0);
    }
  }

  private function createSilentCommands() {
    if (is_object($this->getCmd('action', 'silent_off'))) {
      return;
    }
    $this->ensureCmd('silent', __('Vitesse lente active', __FILE__), 'info', 'binary', 40, array('visible' => false));
    $this->ensureCmd('silent_on', __('Vitesse lente', __FILE__), 'action', 'other', 41, array('link' => 'silent'));
    $this->ensureCmd('silent_off', __('Vitesse normale', __FILE__), 'action', 'other', 42, array('link' => 'silent'));
  }

  /** Crée les commandes manquantes. Les commandes existantes gardent vos personnalisations. */
  public function createCommands(array $_device) {
    $uiClass = somfytahomaMapper::uiClass($_device);
    $actions = somfytahomaMapper::actions($_device);
    $infos = somfytahomaMapper::infos($uiClass, isset($_device['states']) ? $_device['states'] : array());
    $isAwning = $uiClass == 'Awning';
    $hasPosition = array_key_exists('position', $infos) || isset($actions['set_position']);
    $order = 0;

    if ($hasPosition) {
      $this->ensureCmd('position', __('Position', __FILE__), 'info', 'numeric', $order++, array('unit' => '%', 'generic' => 'FLAP_STATE', 'widget' => 'core::shutter', 'range' => true));
    }
    if (array_key_exists('opened', $infos)) {
      $this->ensureCmd('opened', $isAwning ? __('Déployé', __FILE__) : __('Ouvert', __FILE__), 'info', 'binary', $order++, array(
        'generic' => $hasPosition ? '' : 'FLAP_STATE', 'visible' => !$hasPosition, 'widget' => $hasPosition ? '' : 'core::shutter',
      ));
    }
    if (isset($actions['open'])) {
      $this->ensureCmd('open', $isAwning ? __('Déployer', __FILE__) : __('Ouvrir', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_UP'));
    }
    if (isset($actions['stop'])) {
      $this->ensureCmd('stop', __('Stop', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_STOP'));
    }
    if (isset($actions['close'])) {
      $this->ensureCmd('close', $isAwning ? __('Rentrer', __FILE__) : __('Fermer', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_DOWN'));
    }
    if (isset($actions['my'])) {
      $this->ensureCmd('my', __('Position favorite (My)', __FILE__), 'action', 'other', $order++, array());
    }
    if (isset($actions['set_position'])) {
      $this->ensureCmd('set_position', __('Régler la position', __FILE__), 'action', 'slider', $order++, array('unit' => '%', 'generic' => 'FLAP_SLIDER', 'range' => true, 'link' => 'position'));
    }
    if (isset($actions['set_position_slow'])) {
      $this->ensureCmd('set_position_slow', __('Régler la position (silencieux)', __FILE__), 'action', 'slider', $order++, array('unit' => '%', 'range' => true, 'link' => 'position', 'visible' => false));
    }
    if (isset($actions['set_orientation'])) {
      $this->ensureCmd('orientation', __('Orientation des lames', __FILE__), 'info', 'numeric', $order++, array('unit' => '%', 'range' => true, 'visible' => false));
      $this->ensureCmd('set_orientation', __('Régler l\'orientation', __FILE__), 'action', 'slider', $order++, array('unit' => '%', 'range' => true, 'link' => 'orientation'));
    }
    if (isset($actions['silent_on'])) {
      $this->createSilentCommands();
    }
    $optional = array(
      'moving' => array(__('En mouvement', __FILE__), 'binary', array()),
      'my_position' => array(__('Valeur de la position favorite', __FILE__), 'numeric', array('unit' => '%', 'range' => true)),
      'rssi' => array(__('Signal radio', __FILE__), 'numeric', array('unit' => '%', 'range' => true)),
      'battery' => array(__('Batterie', __FILE__), 'numeric', array('unit' => '%', 'range' => true, 'generic' => 'BATTERY')),
    );
    foreach ($optional as $logicalId => $definition) {
      if (array_key_exists($logicalId, $infos)) {
        $this->ensureCmd($logicalId, $definition[0], 'info', $definition[1], $order, $definition[2] + array('visible' => false));
      }
      $order++;
    }
    $this->ensureCmd('available', __('Disponible', __FILE__), 'info', 'binary', $order++, array('visible' => false));
    $this->ensureCmd('execution', __('Dernière exécution', __FILE__), 'info', 'string', $order++, array('visible' => false));
    $this->createFailedCmd();
    $this->ensureCmd('refresh', __('Rafraîchir', __FILE__), 'action', 'other', $order++, array());

    foreach ($actions as $logicalId => $somfyCommand) {
      $cmd = $this->getCmd('action', $logicalId);
      if (is_object($cmd) && $cmd->getConfiguration('somfyCommand') != $somfyCommand) {
        $cmd->setConfiguration('somfyCommand', $somfyCommand);
        $cmd->save();
      }
      if (is_object($cmd) && $somfyCommand == 'goToAlias' && $cmd->getConfiguration('somfyAlias') != somfytahomaMapper::myAlias($_device)) {
        $cmd->setConfiguration('somfyAlias', somfytahomaMapper::myAlias($_device));
        $cmd->save();
      }
    }
  }

  private static function decorateCmd($_cmd) {
    $logicalId = $_cmd->getLogicalId();
    if (!isset(self::ICONS[$logicalId]) || $_cmd->getDisplay('icon') != '') {
      return false;
    }
    $_cmd->setDisplay('icon', '<i class="fas ' . self::ICONS[$logicalId] . '"></i>');
    if (!in_array($logicalId, self::ICON_ONLY)) {
      // Sinon Jeedom remplace le nom par le symbole
      $_cmd->setDisplay('showIconAndNamedashboard', 1);
      $_cmd->setDisplay('showIconAndNamemobile', 1);
    }
    return true;
  }

  /** Ajoute une seule fois les symboles aux commandes existantes, sans toucher à ceux déjà choisis */
  private static function addMissingIcons() {
    if (config::byKey('iconsAdded', __CLASS__, 0) == 1) {
      return;
    }
    foreach (self::byType(__CLASS__) as $eqLogic) {
      foreach ($eqLogic->getCmd() as $cmd) {
        if (self::decorateCmd($cmd)) {
          $cmd->save();
        }
      }
    }
    config::save('iconsAdded', 1, __CLASS__);
  }

  private function ensureCmd($_logicalId, $_name, $_type, $_subType, $_order, array $_options) {
    if (is_object($this->getCmd($_type, $_logicalId))) {
      return;
    }
    $cmd = new somfytahomaCmd();
    $cmd->setEqLogic_id($this->getId());
    $cmd->setEqType(__CLASS__);
    $cmd->setLogicalId($_logicalId);
    $cmd->setName($_name);
    $cmd->setType($_type);
    $cmd->setSubType($_subType);
    $cmd->setOrder($_order);
    $cmd->setIsVisible(isset($_options['visible']) && !$_options['visible'] ? 0 : 1);
    if (!empty($_options['unit'])) {
      $cmd->setUnite($_options['unit']);
    }
    if (!empty($_options['generic'])) {
      $cmd->setGeneric_type($_options['generic']);
    }
    if (!empty($_options['range'])) {
      $cmd->setConfiguration('minValue', 0);
      $cmd->setConfiguration('maxValue', 100);
    }
    if (!empty($_options['widget'])) {
      $cmd->setTemplate('dashboard', $_options['widget']);
      $cmd->setTemplate('mobile', $_options['widget']);
    }
    self::decorateCmd($cmd);
    if (!empty($_options['link'])) {
      $info = $this->getCmd('info', $_options['link']);
      if (is_object($info)) {
        $cmd->setValue($info->getId());
      }
    }
    $cmd->save();
  }

  public function applyDevice(array $_device) {
    if (isset($_device['available'])) {
      $this->checkAndUpdateCmd('available', $_device['available'] ? 1 : 0);
    }
    if (!empty($_device['states'])) {
      $this->applyStates($_device['states']);
    }
  }

  public function applyStates(array $_states) {
    $infos = somfytahomaMapper::infos($this->getConfiguration('uiClass'), $_states);
    foreach ($infos as $logicalId => $value) {
      $this->checkAndUpdateCmd($logicalId, $value);
    }
    if (isset($infos['battery'])) {
      $this->batteryStatus($infos['battery']);
    }
  }

  public function refreshStates() {
    $this->applyStates(self::getClient()->getStates($this->getLogicalId()));
    self::refreshGroups();
  }

  /* -------------------------------- Santé -------------------------------- */

  public static function health() {
    $last = (int) cache::byKey('somfytahoma::lastSuccess')->getValue(0);
    $error = cache::byKey('somfytahoma::lastError')->getValue('');
    $ok = $last > time() - max(300, 4 * self::idleInterval());
    $rows = array(array(
      'test' => __('Connexion Somfy', __FILE__),
      'result' => $ok ? 'OK' : 'NOK',
      'advice' => $ok ? '' : ($error != '' ? $error : __('Vérifiez la configuration et le démon', __FILE__)),
      'state' => $ok,
    ));
    foreach (array('available' => array(__('Volets injoignables', __FILE__), 0), 'failed' => array(__('Volets en échec', __FILE__), 1)) as $logicalId => $definition) {
      $names = array();
      foreach (self::byType(__CLASS__, true) as $eqLogic) {
        $value = $eqLogic->isGroup() ? null : $eqLogic->infoValue($logicalId);
        if (is_numeric($value) && $value == $definition[1]) {
          $names[] = $eqLogic->getName();
        }
      }
      $rows[] = array('test' => $definition[0], 'result' => count($names), 'advice' => implode(', ', $names), 'state' => count($names) == 0);
    }
    return $rows;
  }

  /* -------------------------------- Tuile -------------------------------- */

  /**
   * Couleurs CSS du volet : réglage de l'équipement, sinon celui du plugin.
   * Un store banne garde sa toile rayée tant qu'aucune couleur ne lui est donnée.
   * @param somfytahoma|null $_group groupe qui affiche ce volet : sa couleur, si elle est choisie, prime
   */
  public function getTileStyle($_group = null) {
    $source = (is_object($_group) && $_group->getConfiguration('flapColor') != '') ? $_group : $this;
    $color = $source->getConfiguration('flapColor');
    $custom = $source->getConfiguration('flapCustom');
    if ($color == '') {
      if ($this->getConfiguration('uiClass') == 'Awning') {
        return '';
      }
      $color = config::byKey('flapColor', __CLASS__, 'grey');
      $custom = config::byKey('flapCustom', __CLASS__);
    }
    if ($color == 'custom' && preg_match('/^#[0-9a-f]{6}$/i', (string) $custom)) {
      $joint = '#';
      foreach (str_split(substr($custom, 1), 2) as $channel) {
        $joint .= sprintf('%02x', (int) round(hexdec($channel) * 0.6));
      }
      $shades = array($custom, $custom, $joint);
    } else {
      $definition = isset(self::COLORS[$color]) ? self::COLORS[$color] : self::COLORS['grey'];
      $shades = array_slice($definition, 1);
    }
    return vsprintf('--st-slat:%s;--st-grain:%s;--st-joint:%s;', $shades);
  }

  /** Options de la liste des couleurs, pour les pages de configuration */
  public static function colorOptions() {
    $options = '';
    foreach (self::COLORS as $key => $definition) {
      $options .= '<option value="' . $key . '">' . __($definition[0], __FILE__) . '</option>';
    }
    return $options . '<option value="custom">' . __('Couleur personnalisée', __FILE__) . '</option>';
  }

  /** Réglage de la tuile (onglet « Tuile »), ou '' */
  private function tileOption($_key) {
    $options = $this->getConfiguration('tile');
    return (is_array($options) && isset($options[$_key])) ? $options[$_key] : '';
  }

  /** @return int|null null si le réglage est vide ou n'est pas un nombre */
  private function tileNumber($_key, $_min, $_max) {
    $value = $this->tileOption($_key);
    return is_numeric($value) ? (int) round(max($_min, min($_max, $value))) : null;
  }

  private function tileColor($_key) {
    $value = trim((string) $this->tileOption($_key));
    return preg_match('/^#[0-9a-f]{6}$/i', $value) ? $value : '';
  }

  /** Style du cadre de la tuile : taille exacte, fond, texte, arrondi */
  private function tileFrameStyle($_version) {
    $style = '';
    if ($_version == 'dashboard') {
      // Un design et le dashboard imposent leur propre taille : min et max la verrouillent au pixel près
      foreach (array('width', 'height') as $side) {
        $pixels = $this->tileNumber($side, 40, 4000);
        if ($pixels !== null) {
          $style .= "min-$side:{$pixels}px !important;max-$side:{$pixels}px !important;";
        }
      }
    }
    $background = $this->tileColor('background');
    if ($this->tileOption('transparent') == 1) {
      $style .= 'background:transparent !important;box-shadow:none !important;border-color:transparent !important;';
    } elseif ($background != '') {
      $opacity = $this->tileNumber('opacity', 0, 100);
      $channels = array_map('hexdec', str_split(substr($background, 1), 2));
      $style .= 'background:rgba(' . implode(',', $channels) . ',' . ($opacity === null ? 1 : $opacity / 100) . ') !important;';
    }
    if ($this->tileColor('text') != '') {
      $style .= 'color:' . $this->tileColor('text') . ' !important;';
    }
    $radius = $this->tileNumber('radius', 0, 200);
    if ($radius !== null) {
      $style .= "border-radius:{$radius}px !important;";
    }
    return $style;
  }

  /** Variables CSS du contenu : police, espacement, dessins, boutons */
  private function tileContentStyle($_columns) {
    $style = '--st-columns:' . $_columns . ';';
    foreach (array('fontSize' => array('font-size', 6, 80), 'gap' => array('--st-gap', 0, 200), 'winWidth' => array('--st-win-width', 10, 2000), 'winHeight' => array('--st-win-height', 10, 2000)) as $key => $definition) {
      $value = $this->tileNumber($key, $definition[1], $definition[2]);
      if ($value !== null) {
        $style .= $definition[0] . ':' . $value . 'px;';
      }
    }
    foreach (array('button' => '--st-button', 'frame' => '--st-frame', 'sky' => '--st-sky') as $key => $variable) {
      if ($this->tileColor($key) != '') {
        $style .= $variable . ':' . $this->tileColor($key) . ';';
      }
    }
    return $style;
  }

  /** Données d'un volet pour la tuile : valeurs des infos et identifiants des actions */
  private function tileUnit() {
    $unit = array('infos' => array(), 'actions' => array(), 'awning' => $this->getConfiguration('uiClass') == 'Awning');
    foreach ($this->getCmd() as $cmd) {
      $logicalId = $cmd->getLogicalId();
      if (!$this->isActiveCmd($logicalId)) {
        continue;
      }
      if ($cmd->getType() == 'info') {
        if (in_array($logicalId, array('position', 'orientation', 'opened', 'open_count', 'moving', 'available', 'failed', 'execution', 'silent'))) {
          $unit['infos'][$logicalId] = array('id' => $cmd->getId(), 'value' => $cmd->execCmd());
        }
      } else {
        $unit['actions'][$logicalId] = array('id' => $cmd->getId(), 'name' => $cmd->getName(), 'icon' => $cmd->getDisplay('icon'), 'visible' => $cmd->getIsVisible() == 1);
      }
    }
    return $unit;
  }

  /**
   * Attributs d'un élément de la tuile, rattaché à sa commande comme dans un widget standard :
   * les designs masquent une commande en visant .cmd[data-cmd_id="..."].
   */
  private static function tileClass($_class, $_cmdId) {
    return 'class="' . $_class . ($_cmdId == '' ? '"' : ' cmd" data-cmd_id="' . $_cmdId . '"');
  }

  /** @return string identifiant de la première info présente, ou '' */
  private static function tileInfoId(array $_unit, array $_logicalIds) {
    foreach ($_logicalIds as $logicalId) {
      if (isset($_unit['infos'][$logicalId])) {
        return $_unit['infos'][$logicalId]['id'];
      }
    }
    return '';
  }

  /** Symbole choisi sur la commande dans Jeedom, sinon celui du plugin */
  private static function tileIcon($_logicalId, array $_action) {
    return $_action['icon'] != '' ? $_action['icon'] : '<i class="fas ' . self::ICONS[$_logicalId] . '"></i>';
  }

  /** @param bool $_silent ajoute le bouton de vitesse lente : trop étroit sous chaque volet d'une façade */
  private static function tileButtons(array $_unit, $_silent = false) {
    $html = '';
    foreach (self::ICON_ONLY as $logicalId) {
      if (isset($_unit['actions'][$logicalId]) && $_unit['actions'][$logicalId]['visible']) {
        $action = $_unit['actions'][$logicalId];
        $html .= '<a ' . self::tileClass('stBtn cursor', $action['id']) . ' data-stcmd="' . $action['id'] . '" title="' . htmlspecialchars($action['name'], ENT_QUOTES) . '">' . self::tileIcon($logicalId, $action) . '</a>';
      }
    }
    if ($_silent && isset($_unit['actions']['silent_on'], $_unit['actions']['silent_off']) && $_unit['actions']['silent_on']['visible']) {
      $action = $_unit['actions']['silent_on'];
      $html .= '<a ' . self::tileClass('stBtn stSilent cursor', $action['id']) . ' title="' . htmlspecialchars($action['name'], ENT_QUOTES) . '"><span class="stSlash">' . self::tileIcon('silent_on', $action) . '</span></a>';
    }
    return $html == '' ? '' : '<div class="stButtons">' . $html . '</div>';
  }

  /** Curseur vertical de position, à droite des dessins */
  private static function tileSlider(array $_unit, $_style) {
    if (!isset($_unit['actions']['set_position']) || !$_unit['actions']['set_position']['visible']) {
      return '';
    }
    $action = $_unit['actions']['set_position'];
    $name = htmlspecialchars($action['name'], ENT_QUOTES);
    $labels = $_unit['awning'] ? array(__('Rentré', __FILE__), __('Déployé', __FILE__)) : array(__('Ouvert', __FILE__), __('Fermé', __FILE__));
    return '<div ' . self::tileClass('stSide', $action['id']) . ' style="' . $_style . '"><span>' . $labels[0] . '</span>'
      . '<div class="stSlider" role="slider" tabindex="0" aria-orientation="vertical" aria-valuemin="0" aria-valuemax="100" aria-label="' . $name . '" title="' . $name . '" data-stcmd="' . $action['id'] . '">'
      . '<div class="stRail"><div class="stFill"></div><div class="stThumb"><div class="stBubble"></div></div></div></div>'
      . '<span>' . $labels[1] . '</span></div>';
  }

  /** Curseur horizontal d'orientation des lames, sous les boutons */
  private static function tileOrientation(array $_unit) {
    if (!isset($_unit['actions']['set_orientation']) || !$_unit['actions']['set_orientation']['visible']) {
      return '';
    }
    $action = $_unit['actions']['set_orientation'];
    $value = isset($_unit['infos']['orientation']) ? (int) $_unit['infos']['orientation']['value'] : 0;
    return '<div ' . self::tileClass('stRange', $action['id']) . '>' . self::tileIcon('set_orientation', $action) . '<input type="range" class="stInput" min="0" max="100" step="5" value="' . $value . '" data-stcmd="' . $action['id'] . '" data-stinfo="orientation" title="' . htmlspecialchars($action['name'], ENT_QUOTES) . '"></div>';
  }

  /**
   * Tuile paramétrable, pour un volet ou un groupe. Trois dispositions :
   *  - compact : un dessin et l'état à côté
   *  - windows : un dessin par volet, côte à côte ou en grille
   *  - list    : une ligne par volet
   * Pour l'affichage standard de Jeedom : désactiver le template de widget dans la Configuration avancée.
   */
  public function toHtml($_version = 'dashboard') {
    if ($this->getDisplay('widgetTmpl', 1) == 0) {
      return parent::toHtml($_version);
    }
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $version = jeedom::versionAlias($_version);
    $layout = $this->tileOption('layout');
    if (!in_array($layout, array('windows', 'list'))) {
      $layout = 'compact';
    }
    $isGroup = $this->isGroup();
    $members = $isGroup ? $this->getMembers() : array($this);
    $show = array();
    foreach (array('Title', 'Names', 'Value', 'Status', 'Buttons', 'Slider', 'Refresh') as $element) {
      $show[$element] = $this->tileOption('hide' . $element) != 1;
    }

    $main = $this->tileUnit();
    $units = array();
    $html = '';
    $value = $show['Value'] ? '<div ' . self::tileClass('stValue', self::tileInfoId($main, array('position'))) . '></div>' : '';
    $status = $show['Status'] ? '<div ' . self::tileClass('stStatus', self::tileInfoId($main, array('opened', 'execution'))) . '></div>' : '';
    if ($layout == 'compact') {
      $units['main'] = $main;
      $info = ($value . $status == '') ? '' : '<div class="stInfo">' . $value . $status . '</div>';
      $html = self::tileWindow('main', $main, $this->getTileStyle(), $info, self::tileInfoId($main, array('position', 'opened')));
      $status = '';
    } else {
      $names = $this->getConfiguration('memberName');
      foreach ($members as $member) {
        $id = $member->getId();
        $units[$id] = $isGroup ? $member->tileUnit() : $main;
        $name = (is_array($names) && isset($names[$id]) && trim($names[$id]) != '') ? trim($names[$id]) : $member->getName();
        $units[$id]['name'] = $name;
        // Un volet seul porte déjà son nom dans le titre de la tuile
        $content = ($show['Names'] && $isGroup) ? '<div class="stName">' . htmlspecialchars($name, ENT_QUOTES) . '</div>' : '';
        $content .= $value;
        if ($isGroup && $this->tileOption('memberButtons') == 1) {
          $content .= self::tileButtons($units[$id]);
        }
        $html .= self::tileWindow($id, $units[$id], $member->getTileStyle($this), $content, $isGroup ? '' : self::tileInfoId($main, array('position', 'opened')));
      }
    }

    $slider = $show['Slider'] ? self::tileSlider($main, $this->getTileStyle()) : '';
    $columns = ($layout == 'windows') ? $this->tileNumber('columns', 1, 50) : 1;
    if ($columns === null) {
      $columns = max(1, count($units));
    }
    if ($layout == 'windows' && $this->getDisplay('width', 'auto') == 'auto') {
      // Largeur de départ adaptée au nombre de volets, tant que rien n'a été choisi
      $gap = $this->tileNumber('gap', 0, 200);
      $window = $this->tileNumber('winWidth', 10, 2000);
      $replace['#width#'] = max(120, $columns * (($window === null ? 70 : $window) + ($gap === null ? 10 : $gap)) + 20 + ($slider == '' ? 0 : 55)) . 'px';
    }

    unset($main['actions']['refresh']);
    $strip = function ($_unit) {
      foreach ($_unit['actions'] as $logicalId => $action) {
        $_unit['actions'][$logicalId] = array('id' => $action['id']);
      }
      return $_unit;
    };
    $data = array(
      'main' => $strip($main),
      'units' => array_map($strip, $units),
      'isGroup' => $isGroup,
      'count' => $isGroup ? count($members) : 1,
      'click' => $this->tileOption('click') == 'toggle',
      'text' => array(
        'opened' => __('Ouvert', __FILE__),
        'closed' => __('Fermé', __FILE__),
        'deployed' => __('Déployé', __FILE__),
        'folded' => __('Rentré', __FILE__),
        'allClosed' => __('Tout est fermé', __FILE__),
        'openCount' => __('ouvert(s) sur', __FILE__),
        'empty' => __('Aucun volet dans ce groupe', __FILE__),
        'moving' => __('En mouvement', __FILE__),
        'slow' => __('Vitesse lente active. Cliquez pour repasser en vitesse normale', __FILE__),
        'normal' => __('Vitesse normale. Cliquez pour passer en vitesse lente', __FILE__),
        'running' => self::runningLabel(),
        'failed' => __('Échec', __FILE__),
        'unavailable' => __('Injoignable', __FILE__),
        'groupFailed' => __('Un volet en échec', __FILE__),
        'groupUnavailable' => __('Un volet injoignable', __FILE__),
        'unknown' => __('Sans retour d\'état', __FILE__),
      ),
    );
    $title = trim((string) $this->tileOption('title'));
    if ($title != '') {
      $replace['#name_display#'] = htmlspecialchars($title, ENT_QUOTES);
    }
    if (!$show['Refresh']) {
      $replace['#refresh_id#'] = '';
    }
    $frame = $this->tileFrameStyle($version);
    $replace['#style#'] = trim($replace['#style#'], ';') . ';' . $frame;
    // Taille verrouillée : la poignée de redimensionnement du dashboard n'aurait aucun effet
    $replace['#st_class#'] = 'stWidget' . ($show['Title'] ? '' : ' stNoTitle') . (strpos($frame, 'max-width') === false && strpos($frame, 'max-height') === false ? ' allowResize' : '');
    $replace['#st_layout#'] = 'stLayout-' . $layout . ($data['click'] ? ' stClickable' : '');
    $replace['#st_style#'] = $this->tileContentStyle($columns);
    $replace['#st_units#'] = $html;
    $replace['#st_slider#'] = $slider;
    $replace['#st_footer#'] = $status . ($show['Buttons'] ? self::tileButtons($main, true) : '') . ($show['Slider'] ? self::tileOrientation($main) : '');
    $replace['#st_data#'] = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'somfytahoma', __CLASS__)));
  }

  private static function tileWindow($_key, array $_unit, $_style, $_content, $_cmdId) {
    return '<div class="stUnit' . ($_unit['awning'] ? ' stAwning' : '') . '" data-stunit="' . $_key . '" style="' . $_style . '">'
      . '<div ' . self::tileClass('stWindow', $_cmdId) . '><div class="stFlap"></div></div>' . $_content . '</div>';
  }

  /** Réglages d'une tuile qu'un autre équipement peut reprendre */
  const TILE_KEYS = array(
    'layout', 'width', 'height', 'columns', 'winWidth', 'winHeight', 'gap', 'fontSize',
    'hideTitle', 'hideNames', 'hideValue', 'hideStatus', 'hideButtons', 'hideSlider', 'hideRefresh',
    'memberButtons', 'click', 'background', 'transparent', 'opacity', 'text', 'button', 'frame', 'sky', 'radius',
  );

  /** Garde les seuls réglages réutilisables : ni le titre, ni les volets d'un groupe */
  private static function tileSettings(array $_configuration) {
    $tile = (isset($_configuration['tile']) && is_array($_configuration['tile'])) ? $_configuration['tile'] : array();
    $settings = array('tile' => array());
    foreach (self::TILE_KEYS as $key) {
      $settings['tile'][$key] = (isset($tile[$key]) && is_scalar($tile[$key])) ? (string) $tile[$key] : '';
    }
    foreach (array('flapColor', 'flapCustom') as $key) {
      $settings[$key] = (isset($_configuration[$key]) && is_scalar($_configuration[$key])) ? (string) $_configuration[$key] : '';
    }
    return $settings;
  }

  /**
   * Applique les réglages d'une tuile à d'autres équipements et les enregistre. Chacun garde son titre.
   * @return int nombre d'équipements modifiés
   */
  public static function applyTile(array $_ids, array $_configuration) {
    $settings = self::tileSettings($_configuration);
    $count = 0;
    foreach (array_unique($_ids) as $id) {
      $eqLogic = self::byId($id);
      if (!is_object($eqLogic) || $eqLogic->getEqType_name() != __CLASS__) {
        continue;
      }
      $tile = $settings['tile'];
      $tile['title'] = $eqLogic->tileOption('title');
      $eqLogic->setConfiguration('tile', $tile);
      $eqLogic->setConfiguration('flapColor', $settings['flapColor']);
      $eqLogic->setConfiguration('flapCustom', $settings['flapCustom']);
      $eqLogic->save();
      $count++;
    }
    return $count;
  }

  /** @return array modèles de tuile, par ordre alphabétique : name, settings */
  public static function getTileTemplates() {
    $templates = config::byKey('tileTemplates', __CLASS__, array());
    return is_array($templates) ? $templates : array();
  }

  /** Crée le modèle, ou remplace celui du même nom */
  public static function saveTileTemplate($_name, array $_configuration) {
    $name = trim((string) $_name);
    if ($name == '') {
      throw new Exception(__('Donnez un nom au modèle', __FILE__));
    }
    $templates = self::withoutTemplate($name);
    $templates[] = array('name' => $name, 'settings' => self::tileSettings($_configuration));
    usort($templates, function ($_a, $_b) {
      return strnatcasecmp($_a['name'], $_b['name']);
    });
    config::save('tileTemplates', $templates, __CLASS__);
    return $templates;
  }

  public static function removeTileTemplate($_name) {
    $templates = self::withoutTemplate($_name);
    config::save('tileTemplates', $templates, __CLASS__);
    return $templates;
  }

  private static function withoutTemplate($_name) {
    return array_values(array_filter(self::getTileTemplates(), function ($_template) use ($_name) {
      return $_template['name'] !== (string) $_name;
    }));
  }

  /**
   * Tuile avec des réglages pas encore sauvegardés, pour l'aperçu de la page de configuration.
   * Les classes « eqLogic » et « cmd » sont retirées : à la sauvegarde, Jeedom prendrait sinon
   * l'aperçu pour un nouvel équipement et de nouvelles commandes.
   */
  public function previewHtml(array $_configuration) {
    foreach (array('tile', 'flapColor', 'flapCustom', 'member', 'memberOrder', 'memberName') as $key) {
      if (isset($_configuration[$key])) {
        $this->setConfiguration($key, $_configuration[$key]);
      }
    }
    return str_replace(array('class="eqLogic eqLogic-widget', 'class="cmd '), array('class="eqLogic-widget', 'class="'), $this->toHtml('dashboard'));
  }
}

class somfytahomaCmd extends cmd {

  public function dontRemoveCmd() {
    return true;
  }

  public function execute($_options = array()) {
    if ($this->getType() != 'action') {
      return;
    }
    $eqLogic = $this->getEqLogic();
    if ($this->getLogicalId() == 'refresh') {
      $eqLogic->refreshStates();
      return;
    }
    $eqLogic->sendAction($this->getLogicalId(), isset($_options['slider']) ? $_options['slider'] : null);
  }
}
