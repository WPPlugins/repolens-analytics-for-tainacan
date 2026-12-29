/* RepoLens – Analytics for Tainacan — telas administrativas (busca, copiar, confirmações). */
document.addEventListener('DOMContentLoaded', () => {
	const t = window.aftnAdmin || {};

	// Busca na lista de painéis.
	const search = document.querySelector('#aftn-search');
	if (search) {
		search.addEventListener('input', () => {
			const q = search.value.toLocaleLowerCase('pt-BR');
			document.querySelectorAll('.aftn-list-item, .aftn-panel-card').forEach((x) => {
				x.hidden = !x.textContent.toLocaleLowerCase('pt-BR').includes(q);
			});
		});
	}

	// Copiar shortcode.
	document.addEventListener('click', async (e) => {
		const b = e.target.closest('.aftn-copy');
		if (!b) return;
		try {
			await navigator.clipboard.writeText(b.dataset.copy);
			const old = b.textContent;
			b.textContent = t.copied || 'Copiado';
			setTimeout(() => { b.textContent = old; }, 1500);
		} catch (err) {
			window.prompt(t.copyPrompt || 'Copie o shortcode:', b.dataset.copy);
		}
	});

	// Marcar / desmarcar todos (exportação por metadados).
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-aftn-check]');
		if (!b) return;
		const form = b.closest('form');
		form.querySelectorAll('input[type="checkbox"][name="meta[]"]').forEach((c) => { c.checked = b.dataset.aftnCheck === 'all'; });
	});

	// Selecionar termos elegíveis para exclusão em lote.
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-aftn-check-terms]');
		if (!b) return;
		b.closest('form').querySelectorAll('input[name="terms[]"]:not(:disabled)').forEach((c) => { c.checked = b.dataset.aftnCheckTerms === 'all'; });
	});

	// Confirmação de exclusão.
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-confirm]');
		if (b && !window.confirm(b.dataset.confirm)) e.preventDefault();
	});

	// Atalhos de período no formulário de CSV de acessos.
	document.addEventListener('click', (e) => {
		const a = e.target.closest('[data-aftn-period]');
		if (!a) return;
		e.preventDefault();
		const form = document.querySelector('.aftn-traffic-csv');
		if (!form) return;
		const days = Number(a.dataset.aftnPeriod);
		const to = form.querySelector('[name="to"]');
		const from = form.querySelector('[name="from"]');
		const end = new Date(to.max + 'T12:00:00');
		to.value = to.max;
		if (!days) { from.value = ''; return; }
		const start = new Date(end.getTime() - (days - 1) * 86400000);
		from.value = start.toISOString().slice(0, 10);
	});

	// Campos que enviam o formulário ao mudar (sem JavaScript embutido no HTML).
	document.addEventListener('change', (e) => {
		const el = e.target.closest('[data-aftn-autosubmit]');
		if (el && el.form) el.form.submit();
	});

	// Escolha de várias coleções no criador de painéis.
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-aftn-cols]');
		if (!b) return;
		const form = b.closest('form');
		form.querySelectorAll('.aftn-col-check input').forEach((c) => {
			c.checked = b.dataset.aftnCols === 'all' || (b.dataset.aftnCols === 'filled' && Number(c.dataset.aftnItems) > 0);
		});
	});
	document.addEventListener('submit', (e) => {
		const form = e.target.closest('[data-aftn-cols-form]');
		if (!form) return;
		const ids = Array.from(form.querySelectorAll('.aftn-col-check input:checked')).map((c) => c.value);
		if (!ids.length) {
			e.preventDefault();
			window.alert(t.needCollection || 'Escolha pelo menos uma coleção.');
			return;
		}
		form.querySelector('[name="cols"]').value = ids.join(',');
	});
});
