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

  /** Pendant un mouvement, les événements sont lus à cette cadence (secondes) */
  const FAST_INTERVAL = 2;
  /** Durée maximale de la lecture rapide après une commande (secondes) */
  const FAST_DURATION = 90;
  /** Relecture complète de tous les états (secondes) */
  const FULL_REFRESH = 3600;

  /** Options de connexion supplémentaires, utilisées par les tests automatiques */
  public static $clientOptions = array();

  /** État du démon, conservé d'un cycle à l'autre dans le même processus */
  private static $daemon = array('next' => 0, 'last' => 0, 'listener' => null, 'failures' => 0, 'lastFull' => 0, 'executions' => array());

  /* ------------------------------ Connexion ------------------------------ */

  public static function getClient() {
    return new somfytahomaClient(self::$clientOptions + array(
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
    if ($now < self::$daemon['next']) {
      $fast = self::$daemon['failures'] == 0 && cache::byKey('somfytahoma::fastUntil')->getValue(0) > $now;
      if (!$fast || $now < self::$daemon['last'] + self::FAST_INTERVAL) {
        return;
      }
    }
    self::$daemon['last'] = $now;
    try {
      $client = self::getClient();
      if (self::$daemon['listener'] === null) {
        // S'abonner avant de lire les états, pour ne manquer aucun changement
        self::$daemon['listener'] = $client->registerListener();
        self::$daemon['lastFull'] = 0;
      }
      if ($now - self::$daemon['lastFull'] >= self::FULL_REFRESH) {
        self::updateAll($client->getDevices());
        self::$daemon['lastFull'] = $now;
      }
      self::handleEvents($client->fetchEvents(self::$daemon['listener']));
      if (self::$daemon['failures'] > 0) {
        log::add(__CLASS__, 'info', __('Connexion rétablie', __FILE__));
      }
      self::$daemon['failures'] = 0;
      self::$daemon['next'] = $now + self::idleInterval();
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
      self::$daemon['listener'] = null;
      self::$daemon['next'] = $_now + 5;
      return;
    }
    self::$daemon['failures']++;
    if ($_e->getKind() == somfytahomaException::AUTH) {
      // Insister avec de mauvais identifiants ferait bloquer le compte
      $delay = 3600;
    } else {
      $delay = min(900, 30 * pow(2, min(5, self::$daemon['failures'] - 1)));
    }
    self::$daemon['next'] = $_now + $delay;
    cache::set('somfytahoma::lastError', $_e->getMessage());
    // Une coupure brève n'est pas une erreur : on ne notifie qu'à partir du troisième échec
    $level = ($_e->getKind() == somfytahomaException::AUTH || self::$daemon['failures'] == 3) ? 'error' : 'warning';
    log::add(__CLASS__, $level, $_e->getMessage() . ' - ' . __('nouvel essai dans', __FILE__) . ' ' . $delay . ' s');
  }

  public static function handleEvents(array $_events) {
    foreach ($_events as $event) {
      $name = isset($event['name']) ? $event['name'] : '';
      log::add(__CLASS__, 'debug', 'Evénement ' . $name . ' ' . json_encode($event));
      switch ($name) {
        case 'DeviceStateChangedEvent':
          $eqLogic = self::byDeviceUrl($event);
          if (is_object($eqLogic) && isset($event['deviceStates'])) {
            $eqLogic->applyStates($event['deviceStates']);
          }
          break;
        case 'DeviceAvailableEvent':
        case 'DeviceUnavailableEvent':
          $eqLogic = self::byDeviceUrl($event);
          if (is_object($eqLogic)) {
            $eqLogic->checkAndUpdateCmd('available', $name == 'DeviceAvailableEvent' ? 1 : 0);
          }
          break;
        case 'ExecutionRegisteredEvent':
          self::rememberExecution($event);
          break;
        case 'ExecutionStateChangedEvent':
          self::handleExecutionState($event);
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
    self::$daemon['executions'][$_event['execId']] = $urls;
    // Garde-fou : une exécution dont la fin n'arrive jamais ne doit pas s'accumuler
    self::$daemon['executions'] = array_slice(self::$daemon['executions'], -50, null, true);
    self::startFastPolling();
  }

  private static function handleExecutionState(array $_event) {
    $execId = isset($_event['execId']) ? $_event['execId'] : '';
    $state = isset($_event['newState']) ? $_event['newState'] : '';
    if (!isset(self::$daemon['executions'][$execId])) {
      return;
    }
    if ($state == 'COMPLETED') {
      $text = __('Terminé', __FILE__);
    } elseif ($state == 'FAILED') {
      $reason = !empty($_event['failureType']) ? $_event['failureType'] : '';
      // Un arrêt ou un ordre contraire interrompt l'exécution précédente : ce n'est pas une panne
      if ($reason == 'CMDCANCELLED') {
        $text = __('Interrompu', __FILE__);
      } else {
        $text = trim(__('Échec', __FILE__) . ' ' . $reason);
      }
    } else {
      $text = __('En cours', __FILE__);
    }
    foreach (self::$daemon['executions'][$execId] as $url) {
      $eqLogic = self::byLogicalId($url, __CLASS__);
      if (is_object($eqLogic)) {
        $eqLogic->checkAndUpdateCmd('execution', $text);
      }
    }
    if ($state == 'COMPLETED' || $state == 'FAILED') {
      unset(self::$daemon['executions'][$execId]);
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
      $eqLogic->setConfiguration('protocol', strtoupper((string) strtok($url, ':')));
      $eqLogic->save();
      $eqLogic->createCommands($device);
      $eqLogic->applyDevice($device);
      $result[$isNew ? 'created' : 'updated'][] = $eqLogic->getName();
    }
    foreach (self::byType(__CLASS__) as $eqLogic) {
      if (!isset($seen[$eqLogic->getLogicalId()])) {
        $result['missing'][] = $eqLogic->getName();
        $eqLogic->checkAndUpdateCmd('available', 0);
      }
    }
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

  /* ------------------------------ Équipement ------------------------------ */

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
      $this->ensureCmd('open', $isAwning ? __('Déployer', __FILE__) : __('Ouvrir', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_UP', 'icon' => 'fas fa-arrow-up'));
    }
    if (isset($actions['stop'])) {
      $this->ensureCmd('stop', __('Stop', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_STOP', 'icon' => 'fas fa-stop'));
    }
    if (isset($actions['close'])) {
      $this->ensureCmd('close', $isAwning ? __('Rentrer', __FILE__) : __('Fermer', __FILE__), 'action', 'other', $order++, array('generic' => 'FLAP_DOWN', 'icon' => 'fas fa-arrow-down'));
    }
    if (isset($actions['my'])) {
      $this->ensureCmd('my', __('Position favorite (My)', __FILE__), 'action', 'other', $order++, array('icon' => 'fas fa-star'));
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
    $this->ensureCmd('refresh', __('Rafraîchir', __FILE__), 'action', 'other', $order++, array());

    foreach ($actions as $logicalId => $somfyCommand) {
      $cmd = $this->getCmd('action', $logicalId);
      if (is_object($cmd) && $cmd->getConfiguration('somfyCommand') != $somfyCommand) {
        $cmd->setConfiguration('somfyCommand', $somfyCommand);
        $cmd->save();
      }
    }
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
    if (!empty($_options['icon'])) {
      $cmd->setDisplay('icon', '<i class="' . $_options['icon'] . '"></i>');
    }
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
  }

  /* -------------------------------- Santé -------------------------------- */

  public static function health() {
    $last = (int) cache::byKey('somfytahoma::lastSuccess')->getValue(0);
    $error = cache::byKey('somfytahoma::lastError')->getValue('');
    $ok = $last > time() - max(300, 4 * self::idleInterval());
    return array(array(
      'test' => __('Connexion Somfy', __FILE__),
      'result' => $ok ? 'OK' : 'NOK',
      'advice' => $ok ? '' : ($error != '' ? $error : __('Vérifiez la configuration et le démon', __FILE__)),
      'state' => $ok,
    ));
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
    $somfyCommand = $this->getConfiguration('somfyCommand');
    if ($somfyCommand == '') {
      throw new Exception(__('Commande inconnue, relancez une synchronisation :', __FILE__) . ' ' . $this->getHumanName());
    }
    $command = somfytahomaMapper::buildCommand($this->getLogicalId(), $somfyCommand, isset($_options['slider']) ? $_options['slider'] : null);
    $client = somfytahoma::getClient();
    try {
      $execId = $client->execute($eqLogic->getLogicalId(), array($command), 'Jeedom - ' . $eqLogic->getName());
    } catch (somfytahomaException $e) {
      // File pleine : la box n'a rien exécuté, un second essai est sans risque
      if ($e->getKind() != somfytahomaException::QUEUE) {
        throw $e;
      }
      sleep(3);
      $execId = $client->execute($eqLogic->getLogicalId(), array($command), 'Jeedom - ' . $eqLogic->getName());
    }
    log::add('somfytahoma', 'debug', $this->getHumanName() . ' -> ' . json_encode($command) . ' (' . $execId . ')');
    somfytahoma::startFastPolling();
  }
}
