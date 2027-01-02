<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

/**
 * Traduction entre les équipements Somfy (Overkiz) et les commandes Jeedom.
 *
 * Convention Jeedom : position 0 = fermé, 100 = ouvert.
 * Convention Somfy  : fermeture (closure) 0 = ouvert, 100 = fermé.
 * Pour un store banne, « ouvert » signifie « déployé ».
 *
 * Cette classe ne dépend pas de Jeedom, ce qui permet de la tester seule.
 */
class somfytahomaMapper {

  /** Types d'équipements Somfy pris en charge => libellé */
  const SUPPORTED = array(
    'RollerShutter' => 'Volet roulant',
    'AdjustableSlatsRollerShutter' => 'Volet à lames orientables',
    'SwingingShutter' => 'Volet battant',
    'Shutter' => 'Volet',
    'ExteriorScreen' => 'Store extérieur',
    'Screen' => 'Store intérieur',
    'VenetianBlind' => 'Store vénitien',
    'ExteriorVenetianBlind' => 'Brise-soleil orientable',
    'Awning' => 'Store banne',
    'Curtain' => 'Rideau',
    'Pergola' => 'Pergola',
    'Window' => 'Fenêtre motorisée',
  );

  /** Types inclus dans « Tous les volets » : ni stores, ni fenêtres, ni pergolas */
  const SHUTTERS = array('RollerShutter', 'AdjustableSlatsRollerShutter', 'SwingingShutter', 'Shutter');

  /** Image de chaque type d'équipement, dans core/img */
  const IMAGES = array(
    'RollerShutter' => 'volet',
    'AdjustableSlatsRollerShutter' => 'lames',
    'SwingingShutter' => 'battant',
    'Shutter' => 'volet',
    'ExteriorScreen' => 'store',
    'Screen' => 'store',
    'VenetianBlind' => 'venitien',
    'ExteriorVenetianBlind' => 'venitien',
    'Awning' => 'banne',
    'Curtain' => 'rideau',
    'Pergola' => 'pergola',
    'Window' => 'fenetre',
  );

  /** Raisons d'échec les plus courantes ; le préfixe NONEXEC_/WHILEEXEC_ est ignoré */
  const FAILURES = array(
    'ACTUATORNOANSWER' => 'le moteur ne répond pas',
    'BLOCKED_BY_HAZARD' => 'volet bloqué ou obstacle détecté',
    'OVERHEATING_PROTECTION' => 'moteur en protection thermique',
    'DEVICE_LIMITATION' => 'limite du moteur atteinte',
    'MAINTENANCE_REQUIRED' => 'entretien du moteur nécessaire',
    'BUSY_RADIO_ERROR' => 'radio occupée',
    'PRIORITY_LOCK__RAIN' => 'verrouillé par le capteur de pluie',
    'PRIORITY_LOCK__WIND' => 'verrouillé par le capteur de vent',
    'PRIORITY_LOCK__LOCAL_USER' => 'verrouillé par une commande locale',
    'PRIORITY_LOCK__USER' => 'verrouillé par un utilisateur',
    'PRIORITY_LOCK__SECURITY' => 'verrouillé par la sécurité',
  );

  /** Ces raisons signalent un arrêt ou un ordre contraire, pas une panne */
  const CANCELLED = array('CMDCANCELLED', 'COMMAND_INTERRUPTED');

  public static function failureLabel($_type) {
    $key = preg_replace('/^(NONEXEC|WHILEEXEC)_/', '', (string) $_type);
    if (isset(self::FAILURES[$key])) {
      return self::FAILURES[$key];
    }
    return ($key == '') ? 'raison inconnue' : (string) $_type;
  }

  /**
   * Résultat de chaque équipement à la fin d'une exécution.
   * Dans un groupe, seuls les volets cités dans failedCommands ont échoué.
   * @param array $_urls équipements concernés
   * @return array deviceURL => '' (réussi) ou raison de l'échec
   */
  public static function executionResults(array $_event, array $_urls) {
    $results = array_fill_keys($_urls, '');
    if (!isset($_event['newState']) || $_event['newState'] != 'FAILED') {
      return $results;
    }
    $default = !empty($_event['failureType']) ? $_event['failureType'] : 'UNKNOWN';
    $failed = array();
    if (!empty($_event['failedCommands']) && is_array($_event['failedCommands'])) {
      foreach ($_event['failedCommands'] as $command) {
        if (isset($command['deviceURL'])) {
          $failed[$command['deviceURL']] = !empty($command['failureType']) ? $command['failureType'] : $default;
        }
      }
    }
    return $failed ? array_merge($results, $failed) : array_fill_keys($_urls, $default);
  }

  public static function uiClass(array $_device) {
    if (!empty($_device['definition']['uiClass'])) {
      return $_device['definition']['uiClass'];
    }
    return isset($_device['uiClass']) ? $_device['uiClass'] : '';
  }

  public static function isSupported(array $_device) {
    return !empty($_device['deviceURL']) && isset(self::SUPPORTED[self::uiClass($_device)]);
  }

  /** Noms des commandes Somfy acceptées par l'équipement */
  public static function somfyCommands(array $_device) {
    $names = array();
    if (isset($_device['definition']['commands']) && is_array($_device['definition']['commands'])) {
      foreach ($_device['definition']['commands'] as $command) {
        if (isset($command['commandName'])) {
          $names[] = $command['commandName'];
        }
      }
    }
    return $names;
  }

  /**
   * Positions enregistrées dans le volet, annoncées par les volets récents (ogp) à la place de « my ».
   * Plusieurs numéros peuvent porter le même type : le plus complet est gardé, comme dans l'application Somfy.
   * @return array type (favorite1, ventilation...) => numéro à transmettre à goToAlias
   */
  public static function aliases(array $_device) {
    $result = array();
    $features = array();
    foreach (isset($_device['attributes']) && is_array($_device['attributes']) ? $_device['attributes'] : array() as $attribute) {
      if (!isset($attribute['name'], $attribute['value']) || $attribute['name'] != 'core:SupportedAliases' || !is_array($attribute['value'])) {
        continue;
      }
      foreach ($attribute['value'] as $alias) {
        if (!isset($alias['id'], $alias['type'])) {
          continue;
        }
        $count = isset($alias['features']) && is_array($alias['features']) ? count($alias['features']) : 0;
        if (!isset($result[$alias['type']]) || $count > $features[$alias['type']]) {
          $result[$alias['type']] = (string) $alias['id'];
          $features[$alias['type']] = $count;
        }
      }
    }
    return $result;
  }

  /** @return string numéro de la position favorite, sinon de la position d'aération, ou '' */
  public static function myAlias(array $_device) {
    $aliases = self::aliases($_device);
    foreach (array('favorite1', 'ventilation') as $type) {
      if (isset($aliases[$type])) {
        return $aliases[$type];
      }
    }
    return '';
  }

  /** Vitesse lente des volets ogp. Beaucoup n'annoncent pas leurs options : seule une liste sans « silence » l'exclut. */
  private static function acceptsSilence(array $_device) {
    foreach (isset($_device['attributes']) && is_array($_device['attributes']) ? $_device['attributes'] : array() as $attribute) {
      if (isset($attribute['name'], $attribute['value']) && $attribute['name'] == 'core:SupportedOptions' && is_array($attribute['value'])) {
        return in_array('silence', $attribute['value'], true);
      }
    }
    return true;
  }

  /**
   * Associe chaque action Jeedom à la commande Somfy à envoyer.
   * @return array logicalId => nom de la commande Somfy
   */
  public static function actions(array $_device) {
    $available = self::somfyCommands($_device);
    if (self::uiClass($_device) == 'Awning') {
      $candidates = array(
        'open' => array('deploy', 'open'),
        'close' => array('undeploy', 'close'),
        'set_position' => array('setDeployment'),
      );
    } else {
      $candidates = array(
        'open' => array('open', 'up', 'openSlats'),
        'close' => array('close', 'down', 'closeSlats'),
        'set_position' => array('setClosure'),
        'set_position_slow' => array('setClosureAndLinearSpeed'),
      );
    }
    $candidates += array(
      'stop' => array('stop'),
      'my' => array('my'),
      'set_orientation' => array('setOrientation'),
    );
    $result = array();
    foreach ($candidates as $logicalId => $names) {
      foreach ($names as $name) {
        if (in_array($name, $available)) {
          $result[$logicalId] = $name;
          break;
        }
      }
    }
    if (!isset($result['my']) && in_array('goToAlias', $available) && self::myAlias($_device) != '') {
      $result['my'] = 'goToAlias';
    }
    if (in_array('activateOption', $available) && in_array('deactivateOption', $available) && self::acceptsSilence($_device)) {
      $result['silent_on'] = 'activateOption';
      $result['silent_off'] = 'deactivateOption';
    }
    return $result;
  }

  /**
   * Prépare la commande Somfy.
   * @param string $_logicalId action Jeedom
   * @param string $_somfyCommand commande issue de actions()
   * @param mixed $_slider valeur du curseur (0-100), pour les commandes de position
   */
  public static function buildCommand($_logicalId, $_somfyCommand, $_slider = null) {
    if (strpos($_logicalId, 'silent_') === 0) {
      return array('name' => $_somfyCommand, 'parameters' => array('silence'));
    }
    if (strpos($_logicalId, 'set_') !== 0) {
      return array('name' => $_somfyCommand, 'parameters' => array());
    }
    if (!is_numeric($_slider)) {
      throw new InvalidArgumentException('Valeur de position manquante ou invalide');
    }
    $value = (int) round(max(0, min(100, $_slider)));
    switch ($_somfyCommand) {
      case 'setClosure':
        $parameters = array(100 - $value);
        break;
      case 'setClosureAndLinearSpeed':
        $parameters = array(100 - $value, 'lowspeed');
        break;
      default: // setDeployment, setOrientation
        $parameters = array($value);
    }
    return array('name' => $_somfyCommand, 'parameters' => $parameters);
  }

  /**
   * Convertit les états Somfy en valeurs d'infos Jeedom.
   * Seules les infos présentes dans les états reçus sont renvoyées.
   * @return array logicalId => valeur
   */
  public static function infos($_uiClass, array $_states) {
    $result = array();
    foreach ($_states as $state) {
      if (!isset($state['name']) || !array_key_exists('value', $state) || $state['value'] === null) {
        continue;
      }
      $value = $state['value'];
      switch ($state['name']) {
        case 'core:ClosureState':
          if ($_uiClass != 'Awning' && is_numeric($value)) {
            $result['position'] = self::percent(100 - $value);
          }
          break;
        case 'core:DeploymentState':
          if ($_uiClass == 'Awning' && is_numeric($value)) {
            $result['position'] = self::percent($value);
          }
          break;
        case 'core:OpenClosedState':
        case 'core:SlatsOpenClosedState':
          if ($value === 'open' || $value === 'closed') {
            $result['opened'] = ($value === 'open') ? 1 : 0;
          }
          break;
        case 'core:SlateOrientationState':
          if (is_numeric($value)) {
            $result['orientation'] = self::percent($value);
          }
          break;
        case 'core:MovingState':
          // Le cloud envoie tantôt un booléen, tantôt la chaîne "true"/"false"
          $result['moving'] = ($value === true || $value === 1 || $value === 'true' || $value === '1') ? 1 : 0;
          break;
        case 'core:StatusState':
          $result['available'] = ($value === 'available') ? 1 : 0;
          break;
        case 'core:ActivatedOptionsState':
          $result['silent'] = (is_array($value) ? in_array('silence', $value, true) : strpos((string) $value, 'silence') !== false) ? 1 : 0;
          break;
        case 'core:RSSILevelState':
          if (is_numeric($value)) {
            $result['rssi'] = self::percent($value);
          }
          break;
        case 'core:Memorized1PositionState':
          // 105 signifie « aucune position favorite enregistrée »
          if (is_numeric($value) && $value >= 0 && $value <= 100) {
            $result['my_position'] = self::percent($_uiClass == 'Awning' ? $value : 100 - $value);
          }
          break;
        case 'core:BatteryLevelState':
          if (is_numeric($value)) {
            $result['battery'] = self::percent($value);
          }
          break;
      }
    }
    return $result;
  }

  private static function percent($_value) {
    return (int) round(max(0, min(100, $_value)));
  }
}
