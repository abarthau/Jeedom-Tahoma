/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */

/* Permet la réorganisation des commandes dans l'équipement */
$("#table_cmd").sortable({
  axis: "y",
  cursor: "move",
  items: ".cmd",
  placeholder: "ui-state-highlight",
  tolerance: "intersect",
  forcePlaceholderSize: true
})

/* Fonction permettant l'affichage des commandes dans l'équipement */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display:none;margin-top:5px;" title="{{Commande info liée}}">'
  tr += '<option value="">{{Aucune}}</option>'
  tr += '</select>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '<div style="margin-top:7px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var tr = $('#table_cmd tbody tr').last()
  jeedom.eqLogic.buildSelectCmd({
    id: $('.eqLogicAttr[data-l1key=id]').value(),
    filter: { type: 'info' },
    error: function (error) {
      $('#div_alert').showAlert({ message: error.message, level: 'danger' })
    },
    success: function (result) {
      tr.find('.cmdAttr[data-l1key=value]').append(result)
      tr.setValues(_cmd, '.cmdAttr')
      jeedom.cmd.changeType(tr, init(_cmd.subType))
    }
  })
}

/* Synchronisation avec la box */
document.getElementById('bt_somfytahomaSync').addEventListener('click', function () {
  $.fn.showAlert({ message: '{{Synchronisation en cours...}}', level: 'info' })
  $.ajax({
    type: 'POST',
    url: 'plugins/somfytahoma/core/ajax/somfytahoma.ajax.php',
    data: { action: 'sync' },
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error)
    },
    success: function (data) {
      if (data.state != 'ok') {
        $.fn.showAlert({ message: data.result, level: 'danger' })
        return
      }
      var message = '{{Volets créés :}} ' + data.result.created.length + ', {{mis à jour :}} ' + data.result.updated.length
      if (data.result.missing.length > 0) {
        message += ', {{absents de la box :}} ' + data.result.missing.length
      }
      $.fn.showAlert({ message: message, level: 'success' })
      setTimeout(function () { window.location.reload() }, 1500)
    }
  })
})

/* Page Santé */
document.getElementById('bt_somfytahomaHealth').addEventListener('click', function () {
  var url = 'index.php?v=d&plugin=somfytahoma&modal=health'
  if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function') {
    jeeDialog.dialog({ id: 'jee_modal', title: '{{Santé des volets Somfy}}', contentUrl: url })
  } else {
    $('#md_modal').dialog({ title: '{{Santé des volets Somfy}}' }).load(url).dialog('open')
  }
})

/* Appelée par Jeedom à l'ouverture d'un équipement : un groupe et un volet n'ont pas les mêmes réglages */
function printEqLogic(_eqLogic) {
  var configuration = isset(_eqLogic.configuration) ? _eqLogic.configuration : {}
  var isGroup = configuration.type == 'group'
  var isAll = configuration.allShutters == 1
  $('.somfytahomaDevice').toggle(!isGroup)
  $('.somfytahomaGroup').toggle(isGroup)
  $('.somfytahomaAll').toggle(isAll)
  $('.somfytahomaGroup .somfytahomaMembers').toggle(!isAll)
  $('#in_somfytahomaCustom').toggle(configuration.flapColor == 'custom')
  document.querySelectorAll('#tiletab .stColorText').forEach(syncColorPicker)
  document.getElementById('div_somfytahomaPreview').innerHTML = ''
  refreshTilePreview()
}

/* Le choix libre de la couleur n'apparaît que pour « Couleur personnalisée » */
document.getElementById('sel_somfytahomaColor').addEventListener('change', function () {
  $('#in_somfytahomaCustom').toggle(this.value == 'custom')
})

/* Une couleur vide signifie « celle du thème », ce qu'un sélecteur de couleur ne sait pas exprimer :
   le champ texte porte la valeur, le sélecteur ne fait que la remplir. */
function syncColorPicker(_text) {
  if (/^#[0-9a-f]{6}$/i.test(_text.value)) {
    _text.parentNode.querySelector('.stColorPick').value = _text.value
  }
}

document.querySelectorAll('#tiletab .stColorPick').forEach(function (_pick) {
  _pick.addEventListener('input', function () {
    var text = _pick.parentNode.querySelector('.stColorText')
    text.value = _pick.value
    text.dispatchEvent(new Event('change', { bubbles: true }))
  })
})

/* Réglages affichés à l'écran, sauvegardés ou non */
function readTileConfiguration() {
  var configuration = {}
  document.querySelectorAll('#tiletab .eqLogicAttr, .somfytahomaGroup .eqLogicAttr').forEach(function (_field) {
    var group = _field.getAttribute('data-l2key')
    var key = _field.getAttribute('data-l3key')
    var value = _field.type == 'checkbox' ? (_field.checked ? '1' : '0') : _field.value
    if (key === null) {
      configuration[group] = value
    } else {
      configuration[group] = configuration[group] || {}
      configuration[group][key] = value
    }
  })
  return configuration
}

var tilePreviewTimer = null
var tilePreviewRequest = 0

function refreshTilePreview() {
  clearTimeout(tilePreviewTimer)
  tilePreviewTimer = setTimeout(function () {
    var id = document.querySelector('.eqLogicAttr[data-l1key="id"]').value
    if (id == '') {
      return
    }
    var request = ++tilePreviewRequest
    $.ajax({
      type: 'POST',
      url: 'plugins/somfytahoma/core/ajax/somfytahoma.ajax.php',
      data: { action: 'preview', id: id, configuration: JSON.stringify(readTileConfiguration()) },
      dataType: 'json',
      global: false,
      success: function (data) {
        // Une réponse lente ne doit pas écraser un aperçu plus récent
        if (request != tilePreviewRequest) {
          return
        }
        if (data.state != 'ok') {
          $('#div_somfytahomaPreview').text(data.result)
          return
        }
        $('#div_somfytahomaPreview').html(data.result || '{{Activez et sauvegardez l\'équipement pour voir sa tuile.}}')
      }
    })
  }, 400)
}

/* Un seul aperçu, déplacé dans l'onglet ouvert (Equipement ou Tuile) */
document.querySelectorAll('.nav-tabs a[href="#eqlogictab"], .nav-tabs a[href="#tiletab"]').forEach(function (_tab) {
  _tab.addEventListener('click', function () {
    document.querySelector(_tab.getAttribute('href') + ' .somfytahomaPreviewSlot').appendChild(document.getElementById('div_somfytahomaPreviewBlock'))
  })
})

;['input', 'change'].forEach(function (_type) {
  document.getElementById('tiletab').addEventListener(_type, refreshTilePreview)
  document.querySelector('div.somfytahomaGroup').addEventListener(_type, refreshTilePreview)
})
