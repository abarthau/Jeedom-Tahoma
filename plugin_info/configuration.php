<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect('admin')) {
  include_file('desktop', '404', 'php');
  die();
}
?>
<form class="form-horizontal" id="form_somfytahoma">
  <fieldset>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Mode de connexion}}</label>
      <div class="col-md-4">
        <select class="configKey form-control" data-l1key="mode" id="sel_somfytahomaMode">
          <option value="cloud">{{Cloud Somfy (Connectivity Kit et toutes les box)}}</option>
          <option value="local">{{Local (TaHoma Switch, TaHoma V2, Connexoon)}}</option>
        </select>
      </div>
    </div>

    <div class="somfytahomaMode" data-mode="cloud">
      <div class="alert alert-info">{{Le Connectivity Kit ne propose pas d'API locale : Somfy l'exclut du mode développeur. Il se pilote donc avec le compte Somfy, comme l'application TaHoma.}}</div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{E-mail du compte Somfy}}</label>
        <div class="col-md-4">
          <input class="configKey form-control" data-l1key="username" autocomplete="off">
        </div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Mot de passe}}
          <sup><i class="fas fa-question-circle tooltips" title="{{Celui de l'application TaHoma. Il est chiffré dans la base Jeedom.}}"></i></sup>
        </label>
        <div class="col-md-4">
          <input type="password" class="configKey form-control" data-l1key="password" autocomplete="new-password">
        </div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Intervalle de lecture (secondes)}}
          <sup><i class="fas fa-question-circle tooltips" title="{{De 10 à 300, 30 par défaut. Pendant un mouvement, la lecture passe automatiquement à 2 secondes.}}"></i></sup>
        </label>
        <div class="col-md-2">
          <input type="number" min="10" max="300" class="configKey form-control" data-l1key="interval" placeholder="30">
        </div>
      </div>
    </div>

    <div class="somfytahomaMode" data-mode="local" style="display:none;">
      <div class="alert alert-warning">{{Le mode développeur doit être activé dans l'application TaHoma. Ce mode ne fonctionne pas avec un Connectivity Kit.}}</div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Adresse IP de la box}}</label>
        <div class="col-md-4">
          <input class="configKey form-control" data-l1key="host" placeholder="192.168.1.10">
        </div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Port}}</label>
        <div class="col-md-2">
          <input type="number" class="configKey form-control" data-l1key="port" placeholder="8443">
        </div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Code PIN de la box}}</label>
        <div class="col-md-4">
          <input class="configKey form-control" data-l1key="pin" placeholder="1234-5678-9012">
        </div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Token}}
          <sup><i class="fas fa-question-circle tooltips" title="{{Généré dans le menu Mode développeur de l'application TaHoma. Il est chiffré dans la base Jeedom.}}"></i></sup>
        </label>
        <div class="col-md-4">
          <input type="password" class="configKey form-control" data-l1key="token" autocomplete="new-password">
        </div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Vérifier le certificat de la box}}</label>
        <div class="col-md-4">
          <input type="checkbox" class="configKey" data-l1key="verifySsl" checked>
        </div>
      </div>
    </div>

    <div class="form-group">
      <label class="col-md-4 control-label">{{Alerter en cas d'échec}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Crée un message Jeedom quand un volet ne répond pas ou se bloque, y compris s'il est commandé depuis l'application Somfy.}}"></i></sup>
      </label>
      <div class="col-md-4">
        <input type="checkbox" class="configKey" data-l1key="alertFailure" checked>
      </div>
    </div>

    <div class="form-group">
      <label class="col-md-4 control-label">{{Couleur des volets dans les tuiles}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Couleur par défaut. Chaque volet peut avoir la sienne, dans sa page de configuration.}}"></i></sup>
      </label>
      <div class="col-md-3">
        <select class="configKey form-control" data-l1key="flapColor" id="sel_somfytahomaColor"><?php echo somfytahoma::colorOptions(); ?></select>
      </div>
      <div class="col-md-1">
        <input type="color" class="configKey form-control" data-l1key="flapCustom" id="in_somfytahomaCustom" style="display:none;padding:2px;">
      </div>
    </div>

    <div class="form-group">
      <label class="col-md-4 control-label"></label>
      <div class="col-md-6">
        <a class="btn btn-default" id="bt_somfytahomaTest"><i class="fas fa-plug"></i> {{Tester la connexion}}</a>
        <span class="help-block">{{Sauvegardez avant de tester.}}</span>
      </div>
    </div>
  </fieldset>
</form>
<script>
  (function() {
    var select = document.getElementById('sel_somfytahomaMode')
    var color = document.getElementById('sel_somfytahomaColor')

    function showMode() {
      document.querySelectorAll('#form_somfytahoma .somfytahomaMode').forEach(function(block) {
        block.style.display = (block.getAttribute('data-mode') == (select.value || 'cloud')) ? '' : 'none'
      })
      document.getElementById('in_somfytahomaCustom').style.display = (color.value == 'custom') ? '' : 'none'
    }
    // Jeedom remplit les champs après l'affichage : jQuery et le DOM natif sont écoutés
    $(select).on('change', showMode)
    select.addEventListener('change', showMode)
    $(color).on('change', showMode)
    color.addEventListener('change', showMode)
    showMode()
    setTimeout(showMode, 800)

    document.getElementById('bt_somfytahomaTest').addEventListener('click', function() {
      $.ajax({
        type: 'POST',
        url: 'plugins/somfytahoma/core/ajax/somfytahoma.ajax.php',
        data: { action: 'test' },
        dataType: 'json',
        error: function(request, status, error) {
          handleAjaxError(request, status, error)
        },
        success: function(data) {
          if (data.state != 'ok') {
            $.fn.showAlert({ message: data.result, level: 'danger' })
            return
          }
          $.fn.showAlert({ message: '{{Connexion réussie. Volets et stores trouvés :}} ' + data.result.supported, level: 'success' })
        }
      })
    })
  })()

  // Appelée par Jeedom après la sauvegarde : le démon doit relire la configuration
  window.somfytahoma_postSaveConfiguration = function() {
    jeedom.plugin.deamonStart({
      id: 'somfytahoma',
      forceRestart: 1,
      error: function(error) {
        $.fn.showAlert({ message: error.message, level: 'warning' })
      },
      success: function() {}
    })
  }
</script>
