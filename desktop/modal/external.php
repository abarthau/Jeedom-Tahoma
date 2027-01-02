<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$labels = somfytahoma::linkLabels();
$shutters = somfytahoma::findExternal();
?>
<div id="md_somfytahomaExternal">
  <legend><i class="fas fa-search"></i> {{Volets trouvés dans Jeedom}}</legend>
  <?php
  if (!$shutters) {
    echo '<div class="alert alert-info">{{Aucun volet trouvé dans les autres plugins. Jeedom les reconnaît à leurs types génériques (Volet Bouton Monter, Volet Bouton Descendre...). Vous pouvez aussi créer un volet vide ci-dessous, puis choisir ses commandes.}}</div>';
  } else {
  ?>
    <table class="table table-condensed">
      <thead>
        <tr>
          <th>{{Ajouter}}</th>
          <th>{{Volet}}</th>
          <th>{{Plugin}}</th>
          <th>{{Commandes reconnues}}</th>
        </tr>
      </thead>
      <tbody>
        <?php
        foreach ($shutters as $id => $shutter) {
          $names = array();
          foreach (array_keys($shutter['links']) as $link) {
            $names[] = $labels[$link];
          }
          echo '<tr>';
          echo '<td><input type="checkbox" class="stExternal" data-id="' . $id . '"></td>';
          echo '<td>' . htmlspecialchars($shutter['eqLogic']->getHumanName()) . ($shutter['used'] ? ' <span class="label label-info">{{déjà ajouté}}</span>' : '') . '</td>';
          echo '<td>' . htmlspecialchars($shutter['eqLogic']->getEqType_name()) . '</td>';
          echo '<td>' . htmlspecialchars(implode(', ', $names)) . '</td>';
          echo '</tr>';
        }
        ?>
      </tbody>
    </table>
    <a class="btn btn-success btn-sm" id="bt_somfytahomaImport"><i class="fas fa-plus-circle"></i> {{Ajouter les volets cochés}}</a>
  <?php } ?>
  <br><br>
  <legend><i class="fas fa-plus"></i> {{Créer un volet vide}}</legend>
  <input type="text" class="form-control input-sm" id="in_somfytahomaExternal" placeholder="{{Nom du volet}}" maxlength="120" style="display:inline-block;width:250px;">
  <a class="btn btn-default btn-sm" id="bt_somfytahomaCreateExternal"><i class="fas fa-plus"></i> {{Créer}}</a>
</div>
<script>
  (function() {
    function add(_data) {
      _data.action = 'addExternal'
      tileRequest(_data, function(_created) {
        window.location.href = 'index.php?v=d&m=somfytahoma&p=somfytahoma' + (_created.length == 1 ? '&id=' + _created[0] : '')
      })
    }
    var importButton = document.getElementById('bt_somfytahomaImport')
    if (importButton) {
      importButton.addEventListener('click', function() {
        var ids = []
        document.querySelectorAll('#md_somfytahomaExternal .stExternal:checked').forEach(function(_box) {
          ids.push(_box.getAttribute('data-id'))
        })
        add({ ids: JSON.stringify(ids) })
      })
    }
    document.getElementById('bt_somfytahomaCreateExternal').addEventListener('click', function() {
      add({ name: document.getElementById('in_somfytahomaExternal').value.trim() })
    })
  })()
</script>
