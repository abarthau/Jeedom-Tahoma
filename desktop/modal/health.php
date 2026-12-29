<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}

/** Pastille verte, rouge ou tiret si l'information n'existe pas */
function somfytahoma_badge($_value, $_good, $_yes, $_no) {
  if (!is_numeric($_value)) {
    return '-';
  }
  $ok = ($_value == $_good);
  return '<span class="label label-' . ($ok ? 'success' : 'danger') . '">' . ($ok ? $_yes : $_no) . '</span>';
}

function somfytahoma_level($_value, $_warning, $_danger) {
  if (!is_numeric($_value)) {
    return '-';
  }
  $class = ($_value < $_danger) ? 'danger' : (($_value < $_warning) ? 'warning' : 'success');
  return '<span class="label label-' . $class . '">' . (int) $_value . ' %</span>';
}

$last = (int) cache::byKey('somfytahoma::lastSuccess')->getValue(0);
$connection = somfytahoma::health()[0];
?>
<div class="alert alert-<?php echo $connection['state'] ? 'success' : 'danger'; ?>">
  {{Connexion Somfy :}} <?php echo $connection['result']; ?>
  - {{dernière lecture réussie :}} <?php echo $last > 0 ? date('d/m/Y H:i:s', $last) : '{{jamais}}'; ?>
  <?php echo ($connection['advice'] != '') ? '<br>' . htmlspecialchars($connection['advice']) : ''; ?>
</div>
<table class="table table-condensed table-bordered tablesorter" id="table_healthsomfytahoma">
  <thead>
    <tr>
      <th>{{Volet}}</th>
      <th>{{Protocole}}</th>
      <th>{{Position}}</th>
      <th>{{Disponible}}</th>
      <th>{{Signal radio}}</th>
      <th>{{Batterie}}</th>
      <th>{{Dernière exécution}}</th>
      <th>{{Dernière communication}}</th>
    </tr>
  </thead>
  <tbody>
    <?php
    foreach (somfytahoma::byType('somfytahoma') as $eqLogic) {
      if ($eqLogic->isGroup()) {
        continue;
      }
      $position = $eqLogic->infoValue('position');
      $execution = (string) $eqLogic->infoValue('execution');
      echo '<tr' . ($eqLogic->getIsEnable() == 1 ? '' : ' style="opacity:.5;"') . '>';
      echo '<td><a href="' . $eqLogic->getLinkToConfiguration() . '">' . $eqLogic->getHumanName(true) . '</a></td>';
      echo '<td>' . htmlspecialchars($eqLogic->getConfiguration('protocol')) . '</td>';
      echo '<td>' . (is_numeric($position) ? (int) $position . ' %' : '-') . '</td>';
      echo '<td>' . somfytahoma_badge($eqLogic->infoValue('available'), 1, '{{Oui}}', '{{Non}}') . '</td>';
      echo '<td>' . somfytahoma_level($eqLogic->infoValue('rssi'), 40, 20) . '</td>';
      echo '<td>' . somfytahoma_level($eqLogic->infoValue('battery'), 30, 15) . '</td>';
      echo '<td>' . ($eqLogic->infoValue('failed') == 1 ? '<span class="label label-danger">' . htmlspecialchars($execution) . '</span>' : htmlspecialchars($execution != '' ? $execution : '-')) . '</td>';
      echo '<td>' . htmlspecialchars($eqLogic->getStatus('lastCommunication') ?: '-') . '</td>';
      echo '</tr>';
    }
    ?>
  </tbody>
</table>
