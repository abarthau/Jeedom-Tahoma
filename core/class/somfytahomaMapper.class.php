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
    return $result;
  }

  /**
   * Prépare la commande Somfy.
   * @param string $_logicalId action Jeedom
   * @param string $_somfyCommand commande issue de actions()
   * @param mixed $_slider valeur du curseur (0-100), pour les commandes de position
   */
  public static function buildCommand($_logicalId, $_somfyCommand, $_slider = null) {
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
