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

function openPluginModal(_modal, _title) {
  var url = 'index.php?v=d&plugin=somfytahoma&modal=' + _modal
  if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function') {
    jeeDialog.dialog({ id: 'jee_modal', title: _title, contentUrl: url })
  } else {
    $('#md_modal').dialog({ title: _title }).load(url).dialog('open')
  }
}

document.getElementById('bt_somfytahomaHealth').addEventListener('click', function () {
  openPluginModal('health', '{{Santé des volets Somfy}}')
})

document.getElementById('bt_somfytahomaExternal').addEventListener('click', function () {
  openPluginModal('external', '{{Ajouter des volets d\'autres plugins}}')
})

/* Choix d'une commande à relayer, pour un volet externe */
document.querySelectorAll('.somfytahomaExternal .stPickCmd').forEach(function (_button) {
  _button.addEventListener('click', function () {
    var filter = { type: _button.getAttribute('data-type') }
    if (_button.getAttribute('data-subtype')) {
      filter.subType = _button.getAttribute('data-subtype')
    }
    jeedom.cmd.getSelectModal({ cmd: filter }, function (_result) {
      var field = _button.closest('.input-group').querySelector('.eqLogicAttr')
      field.value = _result.human
      field.dispatchEvent(new Event('change', { bubbles: true }))
    })
  })
})

/* Appelée par Jeedom à l'ouverture d'un équipement : un groupe et un volet n'ont pas les mêmes réglages */
function printEqLogic(_eqLogic) {
  var configuration = isset(_eqLogic.configuration) ? _eqLogic.configuration : {}
  var isGroup = configuration.type == 'group'
  var isAll = configuration.allShutters == 1
  var isExternal = configuration.type == 'external'
  $('.somfytahomaDevice').toggle(!isGroup && !isExternal)
  $('.somfytahomaExternal').toggle(isExternal)
  $('.somfytahomaGroup').toggle(isGroup)
  $('.somfytahomaSingle').toggle(!isGroup)
  $('.somfytahomaAll').toggle(isAll)
  $('.somfytahomaGroup .somfytahomaMembers').toggle(!isAll)
  $('#in_somfytahomaCustom').toggle(configuration.flapColor == 'custom')
  document.querySelectorAll('#tiletab .stColorText').forEach(syncColorPicker)
  document.getElementById('div_somfytahomaPreview').innerHTML = ''
  resetTileTargets(_eqLogic.id)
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

/* ---------- Réutilisation des réglages : modèles et copie ---------- */

function tileRequest(_data, _success) {
  $.ajax({
    type: 'POST',
    url: 'plugins/somfytahoma/core/ajax/somfytahoma.ajax.php',
    data: _data,
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error)
    },
    success: function (data) {
      if (data.state != 'ok') {
        $.fn.showAlert({ message: data.result, level: 'danger' })
        return
      }
      _success(data.result)
    }
  })
}

function showTileTemplates(_templates, _selected) {
  somfytahomaTemplates = _templates
  var select = document.getElementById('sel_somfytahomaTemplate')
  select.innerHTML = ''
  _templates.forEach(function (_template) {
    select.add(new Option(_template.name, _template.name))
  })
  if (_templates.length == 0) {
    select.add(new Option('{{Aucun modèle}}', ''))
  }
  if (_selected) {
    select.value = _selected
  }
  select.disabled = _templates.length == 0
}

/* Remplit le formulaire sans sauvegarder : l'aperçu montre le résultat */
function fillTileConfiguration(_settings) {
  document.querySelectorAll('#tiletab .eqLogicAttr').forEach(function (_field) {
    var group = _field.getAttribute('data-l2key')
    var key = _field.getAttribute('data-l3key')
    if (key == 'title') {
      return
    }
    var value = key === null ? _settings[group] : _settings[group][key]
    value = value === undefined ? '' : value
    if (_field.type == 'checkbox') {
      _field.checked = value == '1'
    } else {
      _field.value = value
    }
    _field.dispatchEvent(new Event('change', { bubbles: true }))
  })
  document.querySelectorAll('#tiletab .stColorText').forEach(syncColorPicker)
}

/* L'équipement ouvert n'est pas proposé comme destination */
function resetTileTargets(_id) {
  document.getElementById('cb_somfytahomaAllTargets').checked = false
  document.querySelectorAll('#div_somfytahomaTargets .stTarget').forEach(function (_target) {
    _target.querySelector('input').checked = false
    _target.style.display = _target.getAttribute('data-id') == _id ? 'none' : ''
  })
}

document.getElementById('cb_somfytahomaAllTargets').addEventListener('change', function () {
  var checked = this.checked
  document.querySelectorAll('#div_somfytahomaTargets .stTarget').forEach(function (_target) {
    _target.querySelector('input').checked = checked && _target.style.display != 'none'
  })
})

document.getElementById('bt_somfytahomaApplyTile').addEventListener('click', function () {
  var ids = []
  document.querySelectorAll('#div_somfytahomaTargets .stTarget').forEach(function (_target) {
    if (_target.querySelector('input').checked) {
      ids.push(_target.getAttribute('data-id'))
    }
  })
  if (ids.length == 0) {
    $.fn.showAlert({ message: '{{Cochez au moins un équipement.}}', level: 'warning' })
    return
  }
  tileRequest({ action: 'applyTile', ids: JSON.stringify(ids), configuration: JSON.stringify(readTileConfiguration()) }, function (_count) {
    resetTileTargets(document.querySelector('.eqLogicAttr[data-l1key="id"]').value)
    $.fn.showAlert({ message: '{{Équipements mis à jour :}} ' + _count, level: 'success' })
  })
})

document.getElementById('bt_somfytahomaSaveTemplate').addEventListener('click', function () {
  var input = document.getElementById('in_somfytahomaTemplate')
  var name = input.value.trim()
  tileRequest({ action: 'saveTemplate', name: name, configuration: JSON.stringify(readTileConfiguration()) }, function (_templates) {
    showTileTemplates(_templates, name)
    input.value = ''
    $.fn.showAlert({ message: '{{Modèle enregistré}}', level: 'success' })
  })
})

document.getElementById('bt_somfytahomaLoadTemplate').addEventListener('click', function () {
  var name = document.getElementById('sel_somfytahomaTemplate').value
  somfytahomaTemplates.forEach(function (_template) {
    if (_template.name === name) {
      fillTileConfiguration(_template.settings)
      $.fn.showAlert({ message: '{{Modèle chargé. Sauvegardez pour l\'appliquer.}}', level: 'info' })
    }
  })
})

document.getElementById('bt_somfytahomaRemoveTemplate').addEventListener('click', function () {
  var name = document.getElementById('sel_somfytahomaTemplate').value
  if (name == '' || !confirm('{{Supprimer le modèle}} « ' + name + ' » ?')) {
    return
  }
  tileRequest({ action: 'removeTemplate', name: name }, function (_templates) {
    showTileTemplates(_templates)
  })
})

showTileTemplates(somfytahomaTemplates)
