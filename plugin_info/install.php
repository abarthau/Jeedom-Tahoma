<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function somfytahoma_install() {
  foreach (array('mode' => 'cloud', 'interval' => 30, 'port' => 8443, 'verifySsl' => 1, 'alertFailure' => 1, 'flapColor' => 'grey') as $key => $value) {
    if (config::byKey($key, 'somfytahoma') === '') {
      config::save($key, $value, 'somfytahoma');
    }
  }
}

function somfytahoma_update() {
  somfytahoma_install();
  somfytahoma::upgrade();
}

function somfytahoma_remove() {
  $cron = cron::byClassAndFunction('somfytahoma', 'pull');
  if (is_object($cron)) {
    $cron->halt();
    $cron->remove();
  }
  foreach (listener::byClass('somfytahoma') as $listener) {
    $listener->remove();
  }
  foreach (array('session', 'fastUntil', 'lastSuccess', 'lastError') as $key) {
    cache::delete('somfytahoma::' . $key);
  }
}
