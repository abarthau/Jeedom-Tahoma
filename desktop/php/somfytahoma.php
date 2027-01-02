<?php
/* This file is part of the "Somfy TaHoma" plugin for Jeedom.
 * Distributed under the GNU General Public License v3 or later. See LICENSE.
 */
if (!isConnect('admin')) {
	throw new Exception('{{401 - Accès non autorisé}}');
}
// Déclaration des variables obligatoires
$plugin = plugin::byId('somfytahoma');
sendVarToJS('eqType', $plugin->getId());
sendVarToJS('somfytahomaTemplates', somfytahoma::getTileTemplates());
$eqLogics = eqLogic::byType($plugin->getId());
?>

<div class="row row-overflow">
	<!-- Page d'accueil du plugin -->
	<div class="col-xs-12 eqLogicThumbnailDisplay">
		<legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
		<!-- Boutons de gestion du plugin -->
		<div class="eqLogicThumbnailContainer">
			<div class="cursor logoPrimary" id="bt_somfytahomaSync">
				<i class="fas fa-sync"></i>
				<br>
				<span>{{Synchroniser}}</span>
			</div>
			<div class="cursor eqLogicAction logoSecondary" data-action="add">
				<i class="fas fa-layer-group"></i>
				<br>
				<span>{{Ajouter un groupe}}</span>
			</div>
			<div class="cursor logoSecondary" id="bt_somfytahomaExternal">
				<i class="fas fa-plus-circle"></i>
				<br>
				<span>{{Ajouter un volet externe}}</span>
			</div>
			<div class="cursor logoSecondary" id="bt_somfytahomaHealth">
				<i class="fas fa-medkit"></i>
				<br>
				<span>{{Santé}}</span>
			</div>
			<div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
				<i class="fas fa-wrench"></i>
				<br>
				<span>{{Configuration}}</span>
			</div>
		</div>
		<legend><i class="fas fa-table"></i> {{Mes volets et stores}}</legend>
		<?php
		if (count($eqLogics) == 0) {
			echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun volet. Renseignez la configuration du plugin, puis cliquez sur Synchroniser}}</div>';
		} else {
			// Champ de recherche
			echo '<div class="input-group" style="margin:5px;">';
			echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
			echo '<div class="input-group-btn">';
			echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
			echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
			echo '</div>';
			echo '</div>';
			// Liste des équipements du plugin
			echo '<div class="eqLogicThumbnailContainer">';
			foreach ($eqLogics as $eqLogic) {
				$opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
				echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
				echo '<img src="' . $eqLogic->getImage() . '"/>';
				echo '<br>';
				echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
				echo '<span class="hiddenAsCard displayTableRight hidden">';
				echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
				echo '</span>';
				echo '</div>';
			}
			echo '</div>';
		}
		?>
	</div> <!-- /.eqLogicThumbnailDisplay -->

	<!-- Page de présentation de l'équipement -->
	<div class="col-xs-12 eqLogic" style="display: none;">
		<!-- barre de gestion de l'équipement -->
		<div class="input-group pull-right" style="display:inline-flex;">
			<span class="input-group-btn">
				<!-- Les balises <a></a> sont volontairement fermées à la ligne suivante pour éviter les espaces entre les boutons. Ne pas modifier -->
				<a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
				</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
				</a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
				</a>
			</span>
		</div>
		<!-- Onglets -->
		<ul class="nav nav-tabs" role="tablist">
			<li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
			<li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
			<li role="presentation"><a href="#tiletab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-palette"></i> {{Tuile}}</a></li>
			<li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
		</ul>
		<div class="tab-content">
			<!-- Onglet de configuration de l'équipement -->
			<div role="tabpanel" class="tab-pane active" id="eqlogictab">
				<!-- Partie gauche de l'onglet "Equipements" -->
				<!-- Paramètres généraux et spécifiques de l'équipement -->
				<form class="form-horizontal">
					<fieldset>
						<div class="col-lg-6">
							<legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
									<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Objet parent}}</label>
								<div class="col-sm-6">
									<select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
										<option value="">{{Aucun}}</option>
										<?php
										$options = '';
										foreach ((jeeObject::buildTree(null, false)) as $object) {
											$options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
										}
										echo $options;
										?>
									</select>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Catégorie}}</label>
								<div class="col-sm-6">
									<?php
									foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
										echo '<label class="checkbox-inline">';
										echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
										echo '</label>';
									}
									?>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Options}}</label>
								<div class="col-sm-6">
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
								</div>
							</div>
							<div class="form-group somfytahomaSingle">
								<label class="col-sm-4 control-label">{{Position d'aération (%)}} <sup><i class="fas fa-question-circle tooltips" title="{{Position envoyée par le bouton vent : 0 = fermé, 100 = ouvert. Vide : position enregistrée dans le volet, s'il en propose une.}}"></i></sup></label>
								<div class="col-sm-3">
									<input type="number" min="0" max="100" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="ventPosition" placeholder="{{Celle du volet}}">
								</div>
							</div>

						</div>

						<!-- Partie droite de l'onglet "Équipement" -->
						<div class="col-lg-6">
							<legend><i class="fas fa-info"></i> {{Informations}}</legend>
							<div class="somfytahomaDevice">
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Type}}</label>
								<div class="col-sm-6">
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="uiClass"></span>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Modèle}}</label>
								<div class="col-sm-6">
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="controllableName"></span>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Protocole}}</label>
								<div class="col-sm-6">
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="protocol"></span>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Positions nommées}} <sup><i class="fas fa-question-circle tooltips" title="{{Annoncées par la box à la dernière synchronisation. favorite1 : position favorite. ventilation : aération.}}"></i></sup></label>
								<div class="col-sm-6">
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="aliases"></span>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Identifiant Somfy}}</label>
								<div class="col-sm-6">
									<span class="eqLogicAttr label label-info" data-l1key="logicalId"></span>
								</div>
							</div>
							</div>
							<div class="somfytahomaExternal" style="display:none;">
								<span class="help-block">{{Ce volet relaie les commandes d'un autre plugin. Ses réglages d'origine ne changent pas.}}</span>
								<div class="form-group">
									<label class="col-sm-4 control-label">{{Type}}</label>
									<div class="col-sm-7">
										<select class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="externalType">
											<?php
											foreach (somfytahomaMapper::SUPPORTED as $type => $label) {
												echo '<option value="' . $type . '">' . $label . '</option>';
											}
											?>
										</select>
									</div>
								</div>
								<?php
								foreach (somfytahoma::linkLabels() as $link => $label) {
									$isInfo = somfytahoma::LINKS[$link][0] == 'info';
									echo '<div class="form-group"><label class="col-sm-4 control-label">' . $label . '</label><div class="col-sm-7"><div class="input-group">';
									echo '<input type="text" class="eqLogicAttr form-control input-sm roundedLeft" data-l1key="configuration" data-l2key="link" data-l3key="' . $link . '" placeholder="' . ($isInfo ? '{{Aucune : position inconnue}}' : '{{Aucune}}') . '">';
									echo '<span class="input-group-btn"><a class="btn btn-default btn-sm roundedRight stPickCmd" data-type="' . ($isInfo ? 'info' : 'action') . '"' . ($link == 'set_position' ? ' data-subtype="slider"' : '') . ' title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a></span>';
									echo '</div></div></div>';
								}
								?>
								<div class="form-group">
									<label class="col-sm-4 control-label">{{Options}}</label>
									<div class="col-sm-7">
										<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="invert">{{Position inversée}} <sup><i class="fas fa-question-circle tooltips" title="{{À cocher si l'autre plugin compte 100 pour un volet fermé.}}"></i></sup></label>
										<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="estimate">{{Supposer la position}} <sup><i class="fas fa-question-circle tooltips" title="{{Sans commande de position : affiche celle du dernier ordre envoyé par Jeedom. Elle est fausse si le volet est actionné autrement.}}"></i></sup></label>
									</div>
								</div>
							</div>
							<div class="somfytahomaGroup" style="display:none;">
								<div class="form-group somfytahomaAll">
									<label class="col-sm-4 control-label">{{Volets du groupe}}</label>
									<div class="col-sm-8"><span class="help-block">{{Tous les volets actifs, y compris ceux ajoutés plus tard. Les stores, pergolas et fenêtres n'en font pas partie.}}</span></div>
								</div>
								<table class="table table-condensed">
									<thead>
										<tr>
											<th class="somfytahomaMembers">{{Inclure}}</th>
											<th>{{Volet}}</th>
											<th>{{Nom dans la tuile}}</th>
											<th style="width:80px;">{{Ordre}}</th>
										</tr>
									</thead>
									<tbody>
										<?php
										foreach ($eqLogics as $eqLogic) {
											if ($eqLogic->isGroup()) {
												continue;
											}
											$id = $eqLogic->getId();
											echo '<tr' . ($eqLogic->isShutter() ? '' : ' class="somfytahomaMembers"') . '>';
											echo '<td class="somfytahomaMembers"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="member" data-l3key="' . $id . '"></td>';
											echo '<td>' . $eqLogic->getHumanName() . '</td>';
											echo '<td><input type="text" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="memberName" data-l3key="' . $id . '" placeholder="' . htmlspecialchars($eqLogic->getName(), ENT_QUOTES) . '"></td>';
											echo '<td><input type="number" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="memberOrder" data-l3key="' . $id . '"></td>';
											echo '</tr>';
										}
										?>
									</tbody>
								</table>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Description}}</label>
								<div class="col-sm-6">
									<textarea class="form-control eqLogicAttr autogrow" data-l1key="comment"></textarea>
								</div>
							</div>
							<div class="somfytahomaPreviewSlot">
								<div id="div_somfytahomaPreviewBlock">
									<legend><i class="fas fa-eye"></i> {{Aperçu}}</legend>
									<span class="help-block">{{L'aperçu suit vos réglages, sans commander les volets. Sauvegardez pour les appliquer.}}</span>
									<div id="div_somfytahomaPreview" style="overflow:auto;padding:20px;pointer-events:none;background:repeating-conic-gradient(rgba(128,128,128,.25) 0 25%, transparent 0 50%) 0 0/20px 20px;"></div>
								</div>
							</div>
						</div>
					</fieldset>
				</form>
			</div><!-- /.tabpanel #eqlogictab-->

			<!-- Onglet de présentation de la tuile -->
			<div role="tabpanel" class="tab-pane" id="tiletab">
				<form class="form-horizontal">
					<fieldset>
						<div class="col-lg-6">
							<legend><i class="fas fa-th-large"></i> {{Disposition}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Présentation}}</label>
								<div class="col-sm-7"><select class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="layout"><option value="">{{Compacte : un dessin et l'état}}</option><option value="windows">{{Façade : un dessin par volet, côte à côte}}</option><option value="list">{{Liste : une ligne par volet}}</option></select></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Largeur × hauteur (px)}} <sup><i class="fas fa-question-circle tooltips" title="{{Taille exacte de la tuile, dans les designs et sur le dashboard. Laissez vide pour redimensionner à la souris.}}"></i></sup></label>
								<div class="col-sm-7"><input type="number" min="40" max="4000" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="width" placeholder="{{auto}}" style="display:inline-block;width:90px;"> × <input type="number" min="40" max="4000" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="height" placeholder="{{auto}}" style="display:inline-block;width:90px;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Volets par ligne}} <sup><i class="fas fa-question-circle tooltips" title="{{Présentation Façade : nombre de colonnes de la grille.}}"></i></sup></label>
								<div class="col-sm-7"><input type="number" min="1" max="50" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="columns" placeholder="{{tous}}" style="display:inline-block;width:90px;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Dessin : largeur × hauteur (px)}} <sup><i class="fas fa-question-circle tooltips" title="{{Vide : en présentation Façade, les dessins remplissent la tuile.}}"></i></sup></label>
								<div class="col-sm-7"><input type="number" min="10" max="4000" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="winWidth" placeholder="{{auto}}" style="display:inline-block;width:90px;"> × <input type="number" min="10" max="4000" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="winHeight" placeholder="{{auto}}" style="display:inline-block;width:90px;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Espacement (px)}}</label>
								<div class="col-sm-7"><input type="number" min="0" max="200" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="gap" placeholder="{{auto}}" style="display:inline-block;width:90px;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Taille du texte (px)}}</label>
								<div class="col-sm-7"><input type="number" min="6" max="80" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="fontSize" placeholder="{{auto}}" style="display:inline-block;width:90px;"></div>
							</div>
							<legend><i class="fas fa-eye-slash"></i> {{Contenu}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Titre}}</label>
								<div class="col-sm-7"><input type="text" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="title" placeholder="{{Nom de l'équipement}}"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Masquer}}</label>
								<div class="col-sm-7"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="hideTitle">{{Titre}}</label> <label class="checkbox-inline somfytahomaGroup"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="hideNames">{{Noms des volets}}</label> <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="hideValue">{{Positions}}</label> <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="hideStatus">{{État}}</label> <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="hideButtons">{{Boutons}}</label> <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="hideSlider">{{Curseur}}</label> <label class="checkbox-inline somfytahomaDevice"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="hideRefresh">{{Rafraîchir}}</label></div>
							</div>
							<div class="form-group somfytahomaGroup">
								<label class="col-sm-4 control-label">{{Boutons par volet}} <sup><i class="fas fa-question-circle tooltips" title="{{Présentations Façade et Liste.}}"></i></sup></label>
								<div class="col-sm-7"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="memberButtons">{{Afficher}}</label></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Clic sur un dessin}} <sup><i class="fas fa-question-circle tooltips" title="{{Sans effet sur un volet RTS, dont la position est inconnue.}}"></i></sup></label>
								<div class="col-sm-7"><select class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="click"><option value="">{{Ne fait rien}}</option><option value="toggle">{{Ouvre ou ferme, et arrête pendant le mouvement}}</option></select></div>
							</div>
							<legend><i class="fas fa-palette"></i> {{Couleurs}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Volets}} <sup><i class="fas fa-question-circle tooltips" title="{{Dans un groupe en Façade ou en Liste, « Par défaut » laisse à chaque volet sa propre couleur.}}"></i></sup></label>
								<div class="col-sm-7">
									<select class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="flapColor" id="sel_somfytahomaColor" style="display:inline-block;width:70%;">
										<option value="">{{Par défaut}}</option>
										<?php echo somfytahoma::colorOptions(); ?>
									</select>
									<input type="color" class="eqLogicAttr" data-l1key="configuration" data-l2key="flapCustom" id="in_somfytahomaCustom" style="display:none;width:36px;height:28px;padding:1px;vertical-align:middle;">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Fond}}</label>
								<div class="col-sm-7"><input type="text" class="eqLogicAttr form-control input-sm stColorText" data-l1key="configuration" data-l2key="tile" data-l3key="background" placeholder="{{thème}}" maxlength="7" style="display:inline-block;width:90px;"> <input type="color" class="stColorPick" style="width:36px;height:28px;padding:1px;vertical-align:middle;"> <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="tile" data-l3key="transparent">{{Transparent}}</label></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Opacité du fond (%)}} <sup><i class="fas fa-question-circle tooltips" title="{{Nécessite une couleur de fond.}}"></i></sup></label>
								<div class="col-sm-7"><input type="number" min="0" max="100" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="opacity" placeholder="100" style="display:inline-block;width:90px;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Texte}}</label>
								<div class="col-sm-7"><input type="text" class="eqLogicAttr form-control input-sm stColorText" data-l1key="configuration" data-l2key="tile" data-l3key="text" placeholder="{{thème}}" maxlength="7" style="display:inline-block;width:90px;"> <input type="color" class="stColorPick" style="width:36px;height:28px;padding:1px;vertical-align:middle;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Boutons}}</label>
								<div class="col-sm-7"><input type="text" class="eqLogicAttr form-control input-sm stColorText" data-l1key="configuration" data-l2key="tile" data-l3key="button" placeholder="{{thème}}" maxlength="7" style="display:inline-block;width:90px;"> <input type="color" class="stColorPick" style="width:36px;height:28px;padding:1px;vertical-align:middle;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Cadre des fenêtres}}</label>
								<div class="col-sm-7"><input type="text" class="eqLogicAttr form-control input-sm stColorText" data-l1key="configuration" data-l2key="tile" data-l3key="frame" placeholder="{{thème}}" maxlength="7" style="display:inline-block;width:90px;"> <input type="color" class="stColorPick" style="width:36px;height:28px;padding:1px;vertical-align:middle;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Ciel}}</label>
								<div class="col-sm-7"><input type="text" class="eqLogicAttr form-control input-sm stColorText" data-l1key="configuration" data-l2key="tile" data-l3key="sky" placeholder="{{thème}}" maxlength="7" style="display:inline-block;width:90px;"> <input type="color" class="stColorPick" style="width:36px;height:28px;padding:1px;vertical-align:middle;"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Arrondi des coins (px)}}</label>
								<div class="col-sm-7"><input type="number" min="0" max="200" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="tile" data-l3key="radius" placeholder="{{auto}}" style="display:inline-block;width:90px;"></div>
							</div>
						</div>
						<div class="col-lg-6">
							<div class="somfytahomaPreviewSlot"></div>
							<legend><i class="fas fa-clone"></i> {{Réutiliser ces réglages}}</legend>
							<div class="form-group">
								<label class="col-sm-3 control-label">{{Modèle}}</label>
								<div class="col-sm-9">
									<select class="form-control input-sm" id="sel_somfytahomaTemplate" style="display:inline-block;width:45%;"></select>
									<a class="btn btn-default btn-sm" id="bt_somfytahomaLoadTemplate"><i class="fas fa-check"></i> {{Utiliser}}</a>
									<a class="btn btn-danger btn-sm" id="bt_somfytahomaRemoveTemplate" title="{{Supprimer le modèle}}"><i class="fas fa-trash"></i></a>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-3 control-label">{{Nouveau modèle}} <sup><i class="fas fa-question-circle tooltips" title="{{Un modèle du même nom est remplacé. Les tuiles qui l'ont déjà utilisé ne changent pas.}}"></i></sup></label>
								<div class="col-sm-9">
									<input type="text" class="form-control input-sm" id="in_somfytahomaTemplate" placeholder="{{Nom du modèle}}" maxlength="60" style="display:inline-block;width:45%;">
									<a class="btn btn-default btn-sm" id="bt_somfytahomaSaveTemplate"><i class="fas fa-save"></i> {{Enregistrer}}</a>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-3 control-label">{{Appliquer à}}</label>
								<div class="col-sm-9">
									<div id="div_somfytahomaTargets" style="max-height:220px;overflow:auto;">
										<div class="checkbox" style="padding-top:0;"><label><input type="checkbox" id="cb_somfytahomaAllTargets"><em>{{Tout cocher}}</em></label></div>
										<?php
										foreach ($eqLogics as $eqLogic) {
											echo '<div class="checkbox stTarget" style="padding-top:0;" data-id="' . $eqLogic->getId() . '"><label><input type="checkbox">' . $eqLogic->getHumanName() . ($eqLogic->isGroup() ? ' <small>({{groupe}})</small>' : '') . '</label></div>';
										}
										?>
									</div>
									<a class="btn btn-primary btn-sm" id="bt_somfytahomaApplyTile"><i class="fas fa-clone"></i> {{Appliquer}}</a>
									<span class="help-block">{{Remplace immédiatement la présentation, la taille, le contenu et les couleurs des équipements cochés. Chacun garde son titre.}}</span>
								</div>
							</div>
						</div>
					</fieldset>
				</form>
			</div><!-- /.tabpanel #tiletab-->

			<!-- Onglet des commandes de l'équipement -->
			<div role="tabpanel" class="tab-pane" id="commandtab">
				<div class="table-responsive">
					<table id="table_cmd" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
								<th style="min-width:200px;width:350px;">{{Nom}}</th>
								<th>{{Type}}</th>
								<th style="min-width:260px;">{{Options}}</th>
								<th>{{Etat}}</th>
								<th style="min-width:80px;width:200px;">{{Actions}}</th>
							</tr>
						</thead>
						<tbody>
						</tbody>
					</table>
				</div>
			</div><!-- /.tabpanel #commandtab-->

		</div><!-- /.tab-content -->
	</div><!-- /.eqLogic -->
</div><!-- /.row row-overflow -->

<!-- Inclusion du fichier javascript du plugin (dossier, nom_du_fichier, extension_du_fichier, id_du_plugin) -->
<?php include_file('desktop', 'somfytahoma', 'js', 'somfytahoma'); ?>
<!-- Inclusion du fichier javascript du core - NE PAS MODIFIER NI SUPPRIMER -->
<?php include_file('core', 'plugin.template', 'js'); ?>
