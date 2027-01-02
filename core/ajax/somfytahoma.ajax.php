<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

try {
  require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');

  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }

  ajax::init();

  $action = init('action');
  if ($action == 'test' || $action == 'sync') {
    $problem = somfytahoma::configurationProblem();
    if ($problem != '') {
      throw new Exception($problem);
    }
  }

  if ($action == 'test') {
    $supported = 0;
    foreach (somfytahoma::getClient()->getDevices() as $device) {
      if (somfytahomaMapper::isSupported($device)) {
        $supported++;
      }
    }
    ajax::success(array('supported' => $supported));
  }

  if ($action == 'sync') {
    ajax::success(somfytahoma::sync());
  }

  if ($action == 'preview') {
    $eqLogic = somfytahoma::byId(init('id'));
    if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'somfytahoma') {
      throw new Exception(__('Equipement introuvable', __FILE__));
    }
    $configuration = json_decode(init('configuration'), true);
    // Rien n'est enregistré ici : les réglages ne servent qu'à dessiner la tuile
    ajax::success($eqLogic->previewHtml(is_array($configuration) ? $configuration : array()));
  }

  if ($action == 'applyTile') {
    $ids = json_decode(init('ids'), true);
    $configuration = json_decode(init('configuration'), true);
    if (!is_array($ids) || !is_array($configuration)) {
      throw new Exception(__('Réglages illisibles', __FILE__));
    }
    ajax::success(somfytahoma::applyTile($ids, $configuration));
  }

  if ($action == 'saveTemplate') {
    $configuration = json_decode(init('configuration'), true);
    if (!is_array($configuration)) {
      throw new Exception(__('Réglages illisibles', __FILE__));
    }
    ajax::success(somfytahoma::saveTileTemplate(init('name'), $configuration));
  }

  if ($action == 'removeTemplate') {
    ajax::success(somfytahoma::removeTileTemplate(init('name')));
  }

  if ($action == 'addExternal') {
    $created = array();
    if (init('name') != '') {
      $created[] = somfytahoma::addExternal(init('name'))->getId();
    } else {
      $ids = json_decode(init('ids'), true);
      $found = somfytahoma::findExternal();
      foreach (is_array($ids) ? $ids : array() as $id) {
        if (isset($found[$id])) {
          $created[] = somfytahoma::addExternal($found[$id]['eqLogic']->getName(), $found[$id]['links'])->getId();
        }
      }
    }
    if (!$created) {
      throw new Exception(__('Cochez au moins un volet, ou donnez un nom', __FILE__));
    }
    ajax::success($created);
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . $action);
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}
