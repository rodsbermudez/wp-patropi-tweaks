/**
 * Scripts administrativos do WP Patropi Tweaks.
 */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var form = document.querySelector('.wp-patropi-wrap form');
		var tabInput = document.querySelector('input[name="wp_patropi_tab"]');

		/**
		 * Preserva o parâmetro ?tab= ao submeter o formulário.
		 */
		if (form && tabInput) {
			form.addEventListener('submit', function () {
				var tab = tabInput.value;
				var action = form.getAttribute('action') || '';

				if (tab && action.indexOf('tab=') === -1) {
					form.setAttribute(
						'action',
						action + (action.indexOf('?') === -1 ? '?' : '&') + 'tab=' + encodeURIComponent(tab)
					);
				}
			});
		}

		/**
		 * Confirma ações destrutivas (ex: limpar spam).
		 */
		var destructiveButtons = document.querySelectorAll('[data-confirm]');
		destructiveButtons.forEach(function (button) {
			button.addEventListener('click', function (event) {
				var message = button.getAttribute('data-confirm');
				if (message && !confirm(message)) {
					event.preventDefault();
				}
			});
		});

		/**
		 * Atualiza label do toggle dinamicamente (opcional).
		 */
		var toggles = document.querySelectorAll('.wp-patropi-toggle input');
		toggles.forEach(function (toggle) {
			var updateLabel = function () {
				var row = toggle.closest('.wp-patropi-toggle-row');
				if (!row) {
					return;
				}
				var label = row.querySelector('.toggle-label');
				if (label) {
					label.textContent = toggle.checked
						? wpPatropi.i18n.enabled
						: wpPatropi.i18n.disabled;
				}
			};

			toggle.addEventListener('change', updateLabel);
			updateLabel();
		});

		/**
		 * Mostra/esconde o campo de quantidade de revisões a manter
		 * e gerencia o estado do botão de limpar revisões.
		 */
		var revisionsMode = document.getElementById('revisions_mode');
		var revisionsKeep = document.getElementById('revisions_keep');
		var revisionsKeepWrapper = document.querySelector('.wp-patropi-revisions-keep');
		var cleanRevisionsButton = document.querySelector('.wp-patropi-clean-revisions');

		if (revisionsMode && revisionsKeep && cleanRevisionsButton) {
			var initialMode = revisionsMode.value;
			var initialKeep = revisionsKeep.value;

			var toggleRevisionsKeep = function () {
				if (revisionsMode.value === 'keep_last') {
					revisionsKeepWrapper.classList.remove('hidden');
				} else {
					revisionsKeepWrapper.classList.add('hidden');
				}
			};

			var updateCleanRevisionsButton = function () {
				var modeChanged = revisionsMode.value !== initialMode;
				var keepChanged = revisionsKeep.value !== initialKeep;
				var saveNotice = cleanRevisionsButton.parentNode.querySelector('.wp-patropi-save-notice');

				if (modeChanged || keepChanged) {
					cleanRevisionsButton.classList.add('disabled');
					cleanRevisionsButton.setAttribute('aria-disabled', 'true');
					cleanRevisionsButton.style.pointerEvents = 'none';
					if (saveNotice) {
						saveNotice.classList.remove('hidden');
					}
				} else {
					cleanRevisionsButton.classList.remove('disabled');
					cleanRevisionsButton.removeAttribute('aria-disabled');
					cleanRevisionsButton.style.pointerEvents = '';
					if (saveNotice) {
						saveNotice.classList.add('hidden');
					}
				}
			};

			revisionsMode.addEventListener('change', function () {
				toggleRevisionsKeep();
				updateCleanRevisionsButton();
			});

			revisionsKeep.addEventListener('input', updateCleanRevisionsButton);

			toggleRevisionsKeep();
			updateCleanRevisionsButton();
		}
	});
})();
