<?php
/* Version minimale de Jeedom, en mémoire, pour exécuter le plugin sans installation. */
if (PHP_SAPI != 'cli') {
  exit;
}
function __($_text, $_file = '') {
  return $_text;
}
class config {
  public static $data = array();
  public static function byKey($_key, $_plugin = 'core', $_default = '') {
    return isset(self::$data[$_key]) && self::$data[$_key] !== '' ? self::$data[$_key] : $_default;
  }
  public static function save($_key, $_value, $_plugin = 'core') {
    self::$data[$_key] = $_value;
    if (method_exists($_plugin, 'postConfig_' . $_key)) {
      call_user_func(array($_plugin, 'postConfig_' . $_key), $_value);
    }
  }
}
class cache {
  public static $data = array();
  private $value;
  public static function byKey($_key) {
    $cache = new self();
    $cache->value = isset(self::$data[$_key]) ? self::$data[$_key] : null;
    return $cache;
  }
  public static function set($_key, $_value, $_lifetime = 0) {
    self::$data[$_key] = $_value;
  }
  public static function delete($_key) {
    unset(self::$data[$_key]);
  }
  public function getValue($_default = '') {
    return $this->value === null || $this->value === '' ? $_default : $this->value;
  }
}
class utils {
  public static function encrypt($_text) {
    return 'crypt:' . base64_encode($_text);
  }
  public static function decrypt($_text) {
    return base64_decode(substr($_text, 6));
  }
}
class log {
  public static $lines = array();
  public static function add($_plugin, $_level, $_message) {
    self::$lines[] = $_level . ' ' . $_message;
  }
}
class jeedom {
  public static function getTmpFolder($_plugin) {
    return sys_get_temp_dir();
  }
  public static function versionAlias($_version) {
    return $_version;
  }
}
class message {
  public static $all = array();
  public static function add($_plugin, $_message, $_action = '', $_logicalId = '') {
    self::$all[] = array($_logicalId, $_message);
  }
  public static function removeAll($_plugin, $_logicalId = '') {
    self::$all = array_values(array_filter(self::$all, function ($_message) use ($_logicalId) {
      return $_message[0] !== $_logicalId;
    }));
  }
}
function getTemplate($_folder, $_version, $_filename, $_plugin) {
  return file_get_contents(__DIR__ . "/../../plugins/$_plugin/$_folder/template/$_version/$_filename.html");
}
function template_replace($_array, $_subject) {
  return str_replace(array_keys($_array), array_values($_array), $_subject);
}
class cron {
  public static function byClassAndFunction($_class, $_function) {
    return null;
  }
}
/* Accesseurs get/set génériques, comme sur les objets Jeedom */
trait stubObject {
  public $data = array();
  public function __call($_method, $_arguments) {
    $key = substr($_method, 3);
    $isMap = in_array($key, array('Configuration', 'Display', 'Template', 'Category', 'Status'));
    if (strpos($_method, 'set') === 0) {
      if ($isMap) {
        $this->data[$key][$_arguments[0]] = $_arguments[1];
      } else {
        $this->data[$key] = $_arguments[0];
      }
      return $this;
    }
    if (strpos($_method, 'get') === 0) {
      if ($isMap) {
        $default = isset($_arguments[1]) ? $_arguments[1] : '';
        return isset($this->data[$key][$_arguments[0]]) ? $this->data[$key][$_arguments[0]] : $default;
      }
      return isset($this->data[$key]) ? $this->data[$key] : '';
    }
    throw new Exception('Méthode Jeedom absente du simulateur : ' . $_method);
  }
}
class eqLogic {
  use stubObject;
  public static $all = array();
  public static function all() {
    return self::$all;
  }
  public static function byId($_id) {
    foreach (self::$all as $eqLogic) {
      if ($eqLogic->getId() == $_id) {
        return $eqLogic;
      }
    }
    return null;
  }
  public static function byType($_type, $_onlyEnable = false) {
    return array_values(array_filter(self::$all, function ($_eqLogic) use ($_type, $_onlyEnable) {
      return $_eqLogic->getEqType_name() == $_type && (!$_onlyEnable || $_eqLogic->getIsEnable() == 1);
    }));
  }
  public static function byLogicalId($_logicalId, $_type) {
    foreach (self::byType($_type) as $eqLogic) {
      if ($eqLogic->getLogicalId() === $_logicalId) {
        return $eqLogic;
      }
    }
    return false;
  }
  public function setName($_name) {
    $this->data['Name'] = trim(str_replace(array('&', '#', ']', '[', '%', "'", '/'), '', $_name));
    return $this;
  }
  public function save() {
    $this->preSave();
    if ($this->getId() == '') {
      // Même ordre d'appel que DB::save dans Jeedom
      $this->preInsert();
      $this->setId(count(self::$all) + 1);
      self::$all[] = $this;
      $this->postInsert();
    }
    $this->postSave();
  }
  public function refreshWidget() {
  }
  public function preSave() {
  }
  public function preInsert() {
  }
  public function postInsert() {
  }
  public function postSave() {
  }
  public function getHumanName() {
    return '[' . $this->getName() . ']';
  }
  public function toHtml($_version = 'dashboard') {
    return 'tuile standard';
  }
  public function postToHtml($_version, $_html) {
    return $_html;
  }
  public function preToHtml($_version = 'dashboard') {
    if (!$this->getIsEnable()) {
      return '';
    }
    $refresh = $this->getCmd('action', 'refresh');
    return array(
      '#id#' => $this->getId(), '#uid#' => 'eqLogic' . $this->getId() . '__1__', '#eqType#' => $this->getEqType_name(),
      '#name_display#' => $this->getName(), '#object_name#' => '', '#refresh_id#' => is_object($refresh) ? $refresh->getId() : '',
      '#class#' => '', '#category#' => 'opening', '#version#' => $_version, '#translate_category#' => '', '#tags#' => '',
      '#width#' => '230px', '#height#' => 'auto', '#style#' => '', '#alert_name#' => '', '#alert_icon#' => '', '#eqLink#' => '#', '#divGraphInfo#' => '',
    );
  }
  public function getCmd($_type = null, $_logicalId = null) {
    if ($_type === null) {
      return array_values(array_filter(cmd::$all, function ($_cmd) {
        return $_cmd->getEqLogic_id() == $this->getId();
      }));
    }
    foreach (cmd::$all as $cmd) {
      if ($cmd->getEqLogic_id() == $this->getId() && $cmd->getType() == $_type && $cmd->getLogicalId() == $_logicalId) {
        return $cmd;
      }
    }
    return false;
  }
  public function checkAndUpdateCmd($_logicalId, $_value) {
    $cmd = $this->getCmd('info', $_logicalId);
    if (is_object($cmd)) {
      $cmd->value = $_value;
    }
  }
  public function batteryStatus($_value) {
    $this->data['battery'] = $_value;
  }
}
class cmd {
  use stubObject;
  public static $all = array();
  public $value = '';
  public static function byId($_id) {
    foreach (self::$all as $cmd) {
      if ($cmd->getId() == $_id) {
        return $cmd;
      }
    }
    return null;
  }
  public static function byGenericType($_generic) {
    return array_values(array_filter(self::$all, function ($_cmd) use ($_generic) {
      return $_cmd->getGeneric_type() == $_generic && is_object($_cmd->getEqLogic());
    }));
  }
  public function execCmd($_options = null) {
    return $this->value;
  }
  public function save() {
    if ($this->getId() == '') {
      foreach (self::$all as $cmd) {
        // Contrainte d'unicité de la base Jeedom
        if ($cmd->getEqLogic_id() == $this->getEqLogic_id() && $cmd->getName() == $this->getName()) {
          throw new Exception('Nom de commande en double : ' . $this->getName());
        }
      }
      $this->setId(count(self::$all) + 1);
      self::$all[] = $this;
    }
  }
  public function getEqLogic() {
    foreach (eqLogic::$all as $eqLogic) {
      if ($eqLogic->getId() == $this->getEqLogic_id()) {
        return $eqLogic;
      }
    }
  }
  public function getHumanName() {
    return '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . ']';
  }
}
/* Commande d'un autre plugin : note les ordres reçus */
class otherCmd extends cmd {
  public static $sent = array();
  public static $error = '';
  public function execCmd($_options = null) {
    if ($this->getType() == 'info') {
      return $this->value;
    }
    if (self::$error != '') {
      throw new Exception(self::$error);
    }
    self::$sent[] = array($this->getLogicalId(), isset($_options['slider']) ? $_options['slider'] : null);
  }
}
class listener {
  use stubObject {
    __call as stubCall;
  }
  public static $all = array();
  public $events = array();
  public $option = array();
  public function __call($_method, $_arguments) {
    return $this->stubCall($_method, $_arguments);
  }
  public static function byClassAndFunction($_class, $_function, $_option = '') {
    foreach (self::$all as $listener) {
      if ($listener->getClass() == $_class && $listener->getFunction() == $_function && $listener->option === $_option) {
        return $listener;
      }
    }
    return false;
  }
  public function setOption($_option) {
    $this->option = $_option;
  }
  public function emptyEvent() {
    $this->events = array();
  }
  public function addEvent($_id) {
    $this->events[] = $_id;
  }
  public function save() {
    if (!in_array($this, self::$all, true)) {
      self::$all[] = $this;
    }
  }
  public function remove() {
    self::$all = array_values(array_filter(self::$all, function ($_listener) {
      return $_listener !== $this;
    }));
  }
  /** Nouvelle valeur d'une commande info, comme cmd::event dans Jeedom */
  public static function fire($_cmd, $_value) {
    $_cmd->value = $_value;
    foreach (self::$all as $listener) {
      if (in_array($_cmd->getId(), $listener->events)) {
        call_user_func(array($listener->getClass(), $listener->getFunction()), $listener->option + array('event_id' => $_cmd->getId(), 'value' => $_value));
      }
    }
  }
}
