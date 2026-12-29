/* RepoLens – Analytics for Tainacan — criador de painéis: lista de gráficos, assistente e prévia ao vivo. */
(function () {
	'use strict';

	const root = document.getElementById('aftn-builder');
	const cfg = window.aftnBuilderConfig;
	if (!root || !cfg) return;

	const T = window.aftnBuilderText || {};
	const fields = {};
	let supported = [];
	function setFields(list) {
		Object.keys(fields).forEach((k) => { delete fields[k]; });
		list.forEach((f) => { fields[f.id] = f; });
		supported = list.filter((f) => f.supported);
	}
	setFields(cfg.fields);
	const isGroup = !!cfg.group;
	const matrix = cfg.matrix || ['stack', 'heat', 'network'];
	const fmt = new Intl.NumberFormat('pt-BR');

	const state = {
		panel: cfg.panel,
		open: -1,
		tab: 'charts',
		dirty: !cfg.id,
		saving: false,
		highlight: -1,
	};
	state.panel.filters = (state.panel.filters || []).map(Number);
	// O PHP envia [] quando não há ajustes; o editor precisa de um objeto.
	if (!state.panel.mapping || Array.isArray(state.panel.mapping)) state.panel.mapping = {};
	state.panel.widgets.forEach((w) => { w.merge = (w.merge || []).map(Number); });
	state.panel.widgets.forEach((w) => { w._auto = false; });
	if (!cfg.id) state.panel.widgets.forEach((w) => { w._auto = true; });

	/* ---------- utilidades ---------- */
	const h = (tag, attrs, ...kids) => {
		const el = document.createElement(tag);
		Object.entries(attrs || {}).forEach(([k, v]) => {
			if (v === false || v === null || v === undefined) return;
			if (k === 'class') el.className = v;
			else if (k === 'html') el.innerHTML = v;
			else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
			else if (v === true) el.setAttribute(k, '');
			else el.setAttribute(k, v);
		});
		kids.flat().forEach((c) => {
			if (c === null || c === undefined || c === false) return;
			el.append(c instanceof Node ? c : document.createTextNode(String(c)));
		});
		return el;
	};
	const icon = (chart) => h('span', { class: 'aftn-ci', html: (cfg.charts[chart] || cfg.charts.bar).icon, 'aria-hidden': 'true' });
	const chartName = (c) => (cfg.charts[c] ? cfg.charts[c].name : c);
	const lower = (s) => String(s).toLocaleLowerCase('pt-BR');
	const sprintf = (tpl, ...a) => { let i = 0; return tpl.replace(/%(\d)\$s|%s/g, (m, n) => (n ? a[n - 1] : a[i++])); };
	const fieldLabel = (w) => {
		if (w.chart === 'fill') return T.fillAll;
		if (!w.field) return T.totalItems;
		return fields[w.field] ? fields[w.field].name : '#' + w.field;
	};

	function autoTitle(w) {
		const t = T.titleTemplates || {};
		if (w.chart === 'fill') return T.fillAll;
		if (!w.field) return T.totalItems;
		const f = fields[w.field];
		if (!f) return w.title;
		if (matrix.includes(w.chart) && w.group && fields[w.group]) return sprintf(t.cross, f.name, fields[w.group].name);
		if (w.chart === 'geo') return sprintf(t.map, f.name);
		if (w.chart === 'card') return f.kind === 'numeric' && w.op === 'sum' ? sprintf(t.sum, lower(f.name)) : sprintf(t.distinct, f.name);
		if (f.kind === 'date') {
			if (w.bin === 'decade') return sprintf(t.byDecade, f.name);
			if (w.bin === 'month') return sprintf(t.byMonth, f.name);
			return sprintf(t.byYear, f.name);
		}
		const merged = (w.merge || []).filter((m) => fields[m]).map((m) => lower(fields[m].name));
		return sprintf(t.byField, [lower(f.name)].concat(merged).join(' + '));
	}

	function newWidget(fieldId, chart) {
		const f = fieldId ? fields[fieldId] : null;
		const w = {
			field: fieldId || 0, title: '', chart, op: 'count', sort: 'auto', limit: 15,
			width: chart === 'card' ? 'quarter' : (chart === 'donut' ? 'third' : (['geo', 'column', 'line', 'stack', 'heat', 'fill'].includes(chart) ? 'full' : 'half')),
			height: 'auto', color: '', multi: false, labels: false, legend: 'pct', cat_colors: {}, group: 0, local: 0, local_value: '', target: 0, target_field: 0, bin: '', gbin: '', _auto: true,
		};
		if (f && f.kind === 'date' && ['column', 'line', 'table', 'bar', 'stack', 'heat'].includes(chart)) w.bin = f.years > 40 ? 'decade' : 'year';
		if (f && chart === 'card') w.op = f.kind === 'numeric' ? 'sum' : 'distinct';
		if (chart === 'donut') w.limit = 6;
		if (chart === 'fill') { w.limit = 50; w.sort = 'asc'; }
		if (chart === 'geo') w.limit = 100;
		if (f && f.hierarchical && f.distinct > 20 && !['table', 'card'].includes(chart)) w.bin = 'root';
		w.title = autoTitle(w);
		return w;
	}

	function touch(rerenderSide) {
		state.dirty = true;
		updateStatus();
		if (rerenderSide) renderSide();
		schedulePreview();
	}

	/* ---------- estrutura ---------- */
	const status = h('span', { class: 'aftn-status', role: 'status' });
	const saveBtn = h('button', { type: 'button', class: 'button aftn-primary button-large', onclick: save }, T.save);
	const titleInput = h('input', {
		class: 'aftn-title-input', type: 'text', value: state.panel.title || '', placeholder: T.titlePh, 'aria-label': T.title,
		oninput: (e) => { state.panel.title = e.target.value; touch(false); },
	});
	const side = h('div', { class: 'aftn-builder-side' });
	const previewBody = h('div', { class: 'aftn-preview-body' });
	const previewState = h('span', { class: 'aftn-preview-state', 'aria-live': 'polite' });
	const preview = h('section', { class: 'aftn-builder-preview', 'aria-label': T.preview },
		h('div', { class: 'aftn-preview-head' }, h('div', {}, h('strong', {}, T.preview), h('span', {}, T.previewHint)), previewState),
		previewBody);

	root.innerHTML = '';
	root.append(
		h('div', { class: 'aftn-builder-bar' },
			h('div', { class: 'aftn-builder-titlebox' },
				h('label', { class: 'aftn-eyebrow' }, T.title + ' · ' + cfg.collection.name + ' (' + fmt.format(cfg.collection.total) + ' ' + T.items + ')'),
				titleInput),
			h('div', { class: 'aftn-builder-actions' }, status, saveBtn)),
		h('div', { class: 'aftn-builder-cols' }, side, preview)
	);

	function updateStatus() {
		status.className = 'aftn-status' + (state.dirty ? ' is-dirty' : ' is-saved');
		status.textContent = state.saving ? T.saving : (state.dirty ? T.unsaved : T.allSaved);
	}

	/* ---------- coluna lateral ---------- */
	function renderSide() {
		const scroll = side.scrollTop;
		side.innerHTML = '';
		const p = state.panel;
		const tabs = [['charts', T.tabCharts]].concat(isGroup ? [['collections', T.tabCollections]] : []).concat([['look', T.tabLook], ['filters', T.tabFilters], ['publish', T.tabPublish]]);
		const bar = h('div', { class: 'aftn-side-tabs', role: 'tablist' });
		tabs.forEach(([k, label]) => bar.append(h('button', {
			type: 'button', role: 'tab', 'aria-selected': state.tab === k ? 'true' : 'false', class: state.tab === k ? 'is-on' : '',
			onclick: () => { state.tab = k; renderSide(); side.scrollTop = 0; },
		}, label)));
		side.append(bar);

		if (state.tab === 'collections' && isGroup) {
			side.append(collectionsTab());
		} else if (state.tab === 'look') {
			side.append(lookTab());
		} else if (state.tab === 'filters') {
			side.append(filtersTab());
		} else if (state.tab === 'publish') {
			side.append(publishTab());
		} else {
			// Descrição.
			side.append(h('div', { class: 'aftn-side-block' },
				h('label', { class: 'aftn-label', for: 'aftn-desc' }, T.description),
				h('textarea', { id: 'aftn-desc', rows: '2', oninput: (e) => { p.description = e.target.value; touch(false); } }, p.description || '')));
			// Gráficos.
			const list = h('ol', { class: 'aftn-wlist' });
			if (!p.widgets.length) list.append(h('li', { class: 'aftn-wempty' }, T.empty));
			p.widgets.forEach((w, i) => list.append(widgetItem(w, i)));
			side.append(h('div', { class: 'aftn-side-block' },
				h('div', { class: 'aftn-side-head aftn-side-head-row' }, h('h2', {}, T.charts + ' (' + p.widgets.length + ')'),
					p.widgets.length > 1 ? h('button', { type: 'button', class: 'button button-small', title: T.organizeHint, onclick: organize }, h('span', { class: 'dashicons dashicons-layout', 'aria-hidden': 'true' }), ' ' + T.organize) : null),
				p.widgets.length > 1 ? h('p', { class: 'aftn-hint aftn-drag-hint' }, T.dragHint) : null,
				list,
				h('button', { type: 'button', class: 'button aftn-add-btn', onclick: () => openAssistant() }, h('span', { class: 'dashicons dashicons-plus-alt2', 'aria-hidden': 'true' }), ' ' + T.add)));
		}
		side.scrollTop = scroll;
	}

	/* Organiza os cartões: números em destaque no topo, depois os gráficos
	   ao longo do tempo, os pequenos lado a lado e o resto. Ajusta as
	   larguras para cada linha somar a largura do painel. */
	const FULL = ['column', 'line', 'stack', 'geo', 'heat', 'network', 'fill'];
	function organize() {
		const ws = state.panel.widgets.slice();
		if (!ws.length) return;
		const kpis = ws.filter((w) => w.chart === 'card');
		const fulls = ws.filter((w) => FULL.includes(w.chart));
		const smalls = ws.filter((w) => w.chart === 'donut');
		const halves = ws.filter((w) => !kpis.includes(w) && !fulls.includes(w) && !smalls.includes(w));
		const out = [];
		const widthFor = (n) => ({ 1: 'full', 2: 'half', 3: 'third', 4: 'quarter' }[n]);
		if (kpis.length === 1) {
			// Um número só: vai ao lado de gráficos pequenos ou de um gráfico largo.
			if (smalls.length === 3) {
				[kpis[0]].concat(smalls.splice(0, 3)).forEach((w) => { w.width = 'quarter'; out.push(w); });
			} else if (smalls.length >= 2) {
				kpis[0].width = 'third'; out.push(kpis[0]);
				smalls.splice(0, 2).forEach((w) => { w.width = 'third'; out.push(w); });
			} else if (fulls.length) {
				kpis[0].width = 'third'; out.push(kpis[0]);
				const f = fulls.shift(); f.width = 'wide'; out.push(f);
			} else if (halves.length) {
				kpis[0].width = 'half'; out.push(kpis[0]);
				const f = halves.shift(); f.width = 'half'; out.push(f);
			} else {
				kpis[0].width = 'third'; out.push(kpis[0]);
			}
		} else {
			// Linhas equilibradas: 5 números = 3 + 2, 7 = 4 + 3...
			const rows = Math.ceil(kpis.length / 4);
			let k = 0;
			for (let r = 0; r < rows; r++) {
				const size = Math.ceil((kpis.length - k) / (rows - r));
				const row = kpis.slice(k, k + size);
				k += size;
				row.forEach((w) => { w.width = widthFor(row.length); out.push(w); });
			}
		}
		if (fulls.length) { const f = fulls.shift(); f.width = 'full'; out.push(f); }
		while (smalls.length >= 3) smalls.splice(0, 3).forEach((w) => { w.width = 'third'; out.push(w); });
		const pairs = smalls.concat(halves);
		for (let k = 0; k < pairs.length; k += 2) {
			const row = pairs.slice(k, k + 2);
			row.forEach((w) => { w.width = row.length === 2 ? 'half' : 'full'; out.push(w); });
		}
		fulls.forEach((w) => { w.width = 'full'; out.push(w); });
		state.panel.widgets = out;
		state.panel.style.layout = 'masonry';
		state.open = -1;
		touch(true);
	}

	/* ---------- painéis de várias coleções ---------- */
	function groupCount() {
		return (state.panel.collections || []).length;
	}
	let groupTimer = null;
	function requestGroup() {
		clearTimeout(groupTimer);
		groupTimer = setTimeout(() => {
			const body = new URLSearchParams({ action: 'aftn_group', _ajax_nonce: cfg.nonce, source: JSON.stringify(sourceDef()) });
			previewState.textContent = T.updating;
			fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body }).then((r) => r.json()).then((j) => {
				if (!j || !j.success) { previewState.textContent = (j && j.data && j.data.message) || T.previewError; return; }
				cfg.collection = j.data.collection;
				cfg.group = j.data.group;
				setFields(j.data.fields);
				renderSide();
				schedulePreview();
			}).catch(() => { previewState.textContent = T.previewError; });
		}, 400);
	}
	function collectionsTab() {
		const p = state.panel;
		const g = cfg.group;
		const wrap = h('div', {});
		const chosen = new Set((p.collections || []).map(Number));
		const setCols = (list) => { p.collections = list; state.dirty = true; updateStatus(); requestGroup(); };

		// Coleções.
		const list = h('div', { class: 'aftn-col-list' });
		g.collections.forEach((c) => {
			const on = chosen.has(c.id);
			list.append(h('label', { class: 'aftn-col-row' + (on ? ' is-on' : '') },
				h('input', {
					type: 'checkbox', checked: on, onchange: (e) => {
						const next = new Set(chosen);
						if (e.target.checked) next.add(c.id); else next.delete(c.id);
						if (!next.size) { e.target.checked = true; alert(T.needCollection); return; }
						setCols(Array.from(next).sort((a, b) => a - b));
					},
				}),
				h('span', {}, c.name), h('small', {}, fmt.format(c.items))));
		});
		const tools = h('div', { class: 'aftn-inline' },
			h('button', { type: 'button', class: 'button button-small', onclick: () => setCols(g.collections.map((c) => c.id)) }, T.allCols),
			h('button', { type: 'button', class: 'button button-small', onclick: () => setCols(g.collections.filter((c) => c.items > 0).map((c) => c.id)) }, T.filledCols));
		wrap.append(h('div', { class: 'aftn-side-block' },
			h('div', { class: 'aftn-side-head' }, h('h2', {}, sprintf(T.colsTitle, groupCount(), g.collections.length))),
			p.source === 'taxonomy' ? h('p', { class: 'aftn-hint' }, T.taxColsHint) : null,
			tools, list));

		// Metadados combinados.
		const comb = h('div', { class: 'aftn-comb-list' });
		const names = g.names || {};
		g.combined.forEach((c) => {
			const own = (p.mapping || {})[c.key];
			const head = h('summary', {}, h('strong', {}, c.name), h('span', { class: 'aftn-cov' + (c.coverage === groupCount() ? ' is-full' : '') }, sprintf(T.coverage, c.coverage, groupCount())), own ? h('em', {}, T.adjusted) : null);
			const body = h('div', { class: 'aftn-comb-body' });
			(p.collections || []).forEach((cid) => {
				const opts = [['0', T.notUse]].concat((g.perField[cid] || []).map((x) => [x.id, x.name + ' — ' + x.kind]));
				const cur = c.members[cid] || 0;
				body.append(h('label', { class: 'aftn-comb-row' }, h('span', {}, names[cid] || '#' + cid), select(opts, cur, (v) => {
					p.mapping = p.mapping || {};
					p.mapping[c.key] = Object.assign({}, p.mapping[c.key] || {});
					p.mapping[c.key][cid] = Number(v);
					state.dirty = true; updateStatus(); requestGroup();
				})));
			});
			if (own) {
				body.append(h('button', { type: 'button', class: 'button button-small', onclick: () => { delete p.mapping[c.key]; state.dirty = true; updateStatus(); requestGroup(); } }, T.resetMapping));
			}
			comb.append(h('details', { class: 'aftn-comb' }, head, body));
		});
		wrap.append(h('div', { class: 'aftn-side-block' },
			h('div', { class: 'aftn-side-head' }, h('h2', {}, T.combTitle)),
			h('p', { class: 'aftn-hint' }, T.combHint),
			g.combined.length ? comb : h('p', { class: 'aftn-wempty' }, T.combEmpty)));
		return wrap;
	}

	function filtersTab() {
		const p = state.panel;
		const checks = h('div', { class: 'aftn-filter-list' });
		supported.filter((f) => !['core_title', 'core_description', 'geocoordinate'].includes(f.kind)).forEach((f) => {
			const on = p.filters.includes(f.id);
			checks.append(h('label', { class: 'aftn-chip-check' + (on ? ' is-on' : '') },
				h('input', {
					type: 'checkbox', checked: on, onchange: (e) => {
						if (e.target.checked) {
							if (p.filters.length >= 8) { e.target.checked = false; alert(T.maxFilters); return; }
							p.filters.push(f.id);
						} else p.filters = p.filters.filter((x) => x !== f.id);
						touch(true);
					},
				}), f.name));
		});
		return h('div', { class: 'aftn-side-block' },
			h('div', { class: 'aftn-side-head' }, h('h2', {}, T.filters)),
			h('p', { class: 'aftn-hint' }, T.filtersHint), checks,
			h('label', { class: 'aftn-switch' },
				h('input', { type: 'checkbox', checked: !!p.crossfilter, onchange: (e) => { p.crossfilter = e.target.checked; touch(false); } }),
				h('span', { 'aria-hidden': 'true' }), T.crossfilter));
	}

	function publishTab() {
		const code = cfg.code;
		return h('div', { class: 'aftn-side-block aftn-code-block' },
			h('div', { class: 'aftn-side-head' }, h('h2', {}, T.code)),
			code ? h('div', { class: 'aftn-code-row' }, h('code', {}, code),
				h('button', { type: 'button', class: 'button button-small', onclick: (e) => copy(code, e.target) }, T.copy))
				: h('p', { class: 'aftn-hint' }, T.newPanel),
			h('ol', { class: 'aftn-publish-steps' }, T.publishSteps.map((x) => h('li', {}, x))));
	}

	/* ---------- aparência do painel ---------- */
	function paletteColors() {
		const st = state.panel.style;
		if (st.palette === 'custom' && st.custom && st.custom.length) return st.custom;
		return (cfg.palettes[st.palette] || cfg.palettes.tainacan).colors;
	}

	function seg(options, value, onpick, label) {
		const g = h('div', { class: 'aftn-seg', role: 'radiogroup', 'aria-label': label || '' });
		options.forEach(([k, text]) => g.append(h('button', {
			type: 'button', role: 'radio', 'aria-checked': k === value ? 'true' : 'false', class: k === value ? 'is-on' : '',
			onclick: () => onpick(k),
		}, text)));
		return g;
	}

	function lookTab() {
		const st = state.panel.style;
		const wrap = h('div', {});
		const set = (k, v, rerender) => { st[k] = v; touch(rerender !== false); };

		// Paleta.
		const grid = h('div', { class: 'aftn-palettes', role: 'radiogroup', 'aria-label': T.palette });
		Object.entries(cfg.palettes).forEach(([k, pal]) => {
			const colors = k === 'custom' ? (st.custom && st.custom.length ? st.custom : ['#cccccc', '#e5e5e5', '#f2f2f2']) : pal.colors;
			const on = st.palette === k;
			grid.append(h('button', {
				type: 'button', role: 'radio', 'aria-checked': on ? 'true' : 'false', class: 'aftn-palette' + (on ? ' is-on' : ''),
				onclick: () => {
					if (k === 'custom' && !(st.custom && st.custom.length)) st.custom = paletteColors().slice(0, 6);
					set('palette', k);
				},
			}, h('span', { class: 'aftn-swatches' }, colors.slice(0, 8).map((c) => h('i', { style: 'background:' + c }))), h('span', {}, pal.name)));
		});
		const palBlock = h('div', { class: 'aftn-side-block' },
			h('div', { class: 'aftn-side-head' }, h('h2', {}, T.palette)),
			h('p', { class: 'aftn-hint' }, T.paletteHint), grid);
		if (st.palette === 'custom') {
			const row = h('div', { class: 'aftn-custom-colors' });
			(st.custom || []).forEach((c, i) => {
				row.append(h('span', { class: 'aftn-custom-color' },
					h('input', { type: 'color', value: c, 'aria-label': T.colorN + ' ' + (i + 1), onchange: (e) => { st.custom[i] = e.target.value; touch(true); } }),
					h('button', { type: 'button', class: 'aftn-icon-btn', 'aria-label': T.remove, title: T.remove, disabled: st.custom.length <= 1, onclick: () => { st.custom.splice(i, 1); touch(true); } }, h('span', { class: 'dashicons dashicons-no-alt' }))));
			});
			if ((st.custom || []).length < 10) {
				row.append(h('button', { type: 'button', class: 'button button-small', onclick: () => { st.custom.push('#888888'); touch(true); } }, '+ ' + T.addColor));
			}
			palBlock.append(h('label', { class: 'aftn-label' }, T.customColors), row);
		}
		const own = state.panel.widgets.filter((w) => w.color).length;
		if (own) {
			palBlock.append(h('p', { class: 'aftn-hint' }, T.ownColors.replace('%s', own)),
				h('button', { type: 'button', class: 'button button-small', onclick: () => { state.panel.widgets.forEach((w) => { w.color = ''; }); touch(true); } }, T.applyPalette));
		}
		wrap.append(palBlock);

		// Organização.
		const ch = cfg.styleChoices;
		wrap.append(h('div', { class: 'aftn-side-block' },
			h('div', { class: 'aftn-side-head' }, h('h2', {}, T.layoutTitle)),
			h('div', { class: 'aftn-layout-pick', role: 'radiogroup', 'aria-label': T.layoutTitle },
				Object.entries(ch.layout).map(([k, label]) => h('button', {
					type: 'button', role: 'radio', 'aria-checked': st.layout === k ? 'true' : 'false', class: 'aftn-layout-opt' + (st.layout === k ? ' is-on' : ''),
					onclick: () => set('layout', k),
				}, h('span', { class: 'aftn-layout-ico aftn-layout-ico-' + k, 'aria-hidden': 'true' }, h('i'), h('i'), h('i'), h('i')), h('span', {}, label)))),
			h('button', { type: 'button', class: 'button', onclick: organize }, h('span', { class: 'dashicons dashicons-layout', 'aria-hidden': 'true' }), ' ' + T.organize),
			h('p', { class: 'aftn-hint' }, T.organizeHint)));

		// Cartões.
		wrap.append(h('div', { class: 'aftn-side-block' },
			h('div', { class: 'aftn-side-head' }, h('h2', {}, T.cardsLook)),
			row(T.cards, seg(Object.entries(ch.cards), st.cards, (v) => set('cards', v))),
			row(T.corners, seg(Object.entries(ch.corners), st.corners, (v) => set('corners', v))),
			row(T.gap, seg(Object.entries(ch.gap), st.gap, (v) => set('gap', v))),
			row(T.kpiSize, seg(Object.entries(ch.kpi_size), st.kpi_size, (v) => set('kpi_size', v))),
			row(T.titleColor, h('div', { class: 'aftn-inline' },
				seg([['', T.default], ['own', T.own]], st.title_color ? 'own' : '', (v) => set('title_color', v ? (st.title_color || '#187181') : '')),
				st.title_color ? h('input', { type: 'color', value: st.title_color, 'aria-label': T.titleColor, onchange: (e) => set('title_color', e.target.value) }) : null))));

		// Elementos visíveis.
		const shows = h('div', {});
		Object.entries(T.shows).forEach(([k, label]) => shows.append(h('label', { class: 'aftn-switch' },
			h('input', { type: 'checkbox', checked: !!st[k], onchange: (e) => set(k, e.target.checked, false) }),
			h('span', { 'aria-hidden': 'true' }), label)));
		wrap.append(h('div', { class: 'aftn-side-block' }, h('div', { class: 'aftn-side-head' }, h('h2', {}, T.showTitle)), shows));
		return wrap;
	}

	function copy(text, btn) {
		const done = () => { const o = btn.textContent; btn.textContent = T.copied; setTimeout(() => { btn.textContent = o; }, 1500); };
		if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, () => window.prompt('', text));
		else window.prompt('', text);
	}

	function move(i, d) {
		const ws = state.panel.widgets;
		const j = i + d;
		if (j < 0 || j >= ws.length) return;
		[ws[i], ws[j]] = [ws[j], ws[i]];
		if (state.open === i) state.open = j;
		else if (state.open === j) state.open = i;
		touch(true);
	}

	function widgetItem(w, i) {
		const open = state.open === i;
		const li = h('li', { class: 'aftn-witem' + (open ? ' is-open' : '') + (state.highlight === i ? ' is-hl' : ''), 'data-index': i, draggable: open ? false : 'true' });
		const head = h('div', { class: 'aftn-whead' },
			h('span', { class: 'aftn-grip dashicons dashicons-move', title: T.drag, 'aria-hidden': 'true' }),
			icon(w.chart),
			h('button', {
				type: 'button', class: 'aftn-wtitle', 'aria-expanded': open ? 'true' : 'false',
				onclick: () => { state.open = open ? -1 : i; renderSide(); focusPreview(i); },
			}, h('strong', {}, w.title || chartName(w.chart)), h('small', {}, chartName(w.chart) + ' · ' + fieldLabel(w))),
			h('span', { class: 'aftn-wtools' },
				h('button', { type: 'button', class: 'aftn-icon-btn', title: T.moveUp, 'aria-label': T.moveUp, disabled: i === 0, onclick: () => move(i, -1) }, h('span', { class: 'dashicons dashicons-arrow-up-alt2' })),
				h('button', { type: 'button', class: 'aftn-icon-btn', title: T.moveDown, 'aria-label': T.moveDown, disabled: i === state.panel.widgets.length - 1, onclick: () => move(i, 1) }, h('span', { class: 'dashicons dashicons-arrow-down-alt2' })),
				h('button', {
					type: 'button', class: 'aftn-icon-btn', title: T.duplicate, 'aria-label': T.duplicate, onclick: () => {
						if (state.panel.widgets.length >= 30) { alert(T.maxWidgets); return; }
						const c = JSON.parse(JSON.stringify(w)); c._auto = false;
						state.panel.widgets.splice(i + 1, 0, c); state.open = i + 1; touch(true);
					},
				}, h('span', { class: 'dashicons dashicons-admin-page' })),
				h('button', {
					type: 'button', class: 'aftn-icon-btn aftn-icon-danger', title: T.remove, 'aria-label': T.remove, onclick: () => {
						if (!window.confirm(T.removeConfirm)) return;
						state.panel.widgets.splice(i, 1);
						if (state.open === i) state.open = -1; else if (state.open > i) state.open--;
						touch(true);
					},
				}, h('span', { class: 'dashicons dashicons-trash' }))));
		li.append(head);
		if (open) li.append(widgetEditor(w, i));

		// Arrastar para reordenar.
		li.addEventListener('dragstart', (e) => { e.dataTransfer.setData('text/plain', String(i)); li.classList.add('is-drag'); });
		li.addEventListener('dragend', () => li.classList.remove('is-drag'));
		li.addEventListener('dragover', (e) => { e.preventDefault(); li.classList.add('is-over'); });
		li.addEventListener('dragleave', () => li.classList.remove('is-over'));
		li.addEventListener('drop', (e) => {
			e.preventDefault();
			const from = Number(e.dataTransfer.getData('text/plain'));
			if (Number.isNaN(from) || from === i) return;
			const ws = state.panel.widgets;
			const [it] = ws.splice(from, 1);
			ws.splice(i, 0, it);
			state.open = -1;
			touch(true);
		});
		return li;
	}

	/* ---------- edição de um gráfico ---------- */
	function select(options, value, onchange, attrs) {
		const s = h('select', Object.assign({ onchange: (e) => onchange(e.target.value) }, attrs || {}));
		options.forEach(([v, label]) => s.append(h('option', { value: v, selected: String(v) === String(value) }, label)));
		return s;
	}
	const row = (label, control, hint) => h('div', { class: 'aftn-frow' }, h('label', { class: 'aftn-label' }, label), control, hint ? h('p', { class: 'aftn-hint' }, hint) : null);

	function chartsFor(w) {
		if (w.chart === 'fill') return ['fill'];
		if (!w.field) return ['card'];
		const f = fields[w.field] || {};
		const rec = f.suggest || [];
		const all = Object.keys(cfg.charts).filter((c) => c !== 'fill' && (c !== 'geo' || f.kind === 'geocoordinate'));
		return rec.concat(all.filter((c) => !rec.includes(c)));
	}

	function setChart(w, c) {
		const f = fields[w.field];
		w.chart = c;
		if (f && f.kind === 'date' && !w.bin && !['card', 'geo', 'cloud', 'donut', 'tree'].includes(c)) w.bin = f.years > 40 ? 'decade' : 'year';
		if (c === 'card' && f) w.op = f.kind === 'numeric' ? 'sum' : 'distinct';
		if (c !== 'card' && w.op !== 'count' && !['sum', 'avg', 'min', 'max'].includes(w.op)) w.op = 'count';
		if (matrix.includes(c) && !w.group) {
			const other = supported.find((x) => x.id !== w.field && ['taxonomy', 'simple', 'control', 'date'].includes(x.kind) && x.distinct >= 2 && x.distinct <= 60);
			if (other) w.group = other.id;
		}
		if (w._auto) w.title = autoTitle(w);
	}

	function widgetEditor(w, i) {
		const f = fields[w.field];
		const box = h('div', { class: 'aftn-weditor' });

		// O que mostrar.
		const opts = [['total', T.totalItems], ['fill', T.fillAll]].concat(
			supported.map((x) => ['f' + x.id, x.name + ' — ' + x.kind_label])
		);
		const cur = w.chart === 'fill' ? 'fill' : (w.field ? 'f' + w.field : 'total');
		box.append(row(T.whatShow, select(opts, cur, (v) => {
			if (v === 'total') { w.field = 0; w.chart = 'card'; w.op = 'count'; }
			else if (v === 'fill') { w.field = 0; w.chart = 'fill'; w.limit = 50; }
			else {
				w.field = Number(v.slice(1));
				const nf = fields[w.field];
				w.bin = ''; w.target = 0; w.target_field = 0;
				w._auto = true;
				setChart(w, (nf && nf.suggest && nf.suggest[0]) || 'bar');
			}
			if (w._auto) w.title = autoTitle(w);
			touch(true);
		})));

		// Juntar com outros metadados (mesmo gráfico, categorias somadas).
		if (w.field && w.chart !== 'fill' && !w.target && f && !['geocoordinate', 'numeric', 'date'].includes(f.kind)) {
			w.merge = (w.merge || []).filter((m) => fields[m] && m !== w.field);
			const chips = h('div', { class: 'aftn-filter-list' });
			supported.filter((x) => x.id !== w.field && !['geocoordinate', 'numeric', 'date', 'core_title', 'core_description'].includes(x.kind)).forEach((x) => {
				const on = w.merge.includes(x.id);
				chips.append(h('label', { class: 'aftn-chip-check' + (on ? ' is-on' : '') },
					h('input', {
						type: 'checkbox', checked: on, onchange: (e) => {
							if (e.target.checked) {
								if (w.merge.length >= 5) { e.target.checked = false; return; }
								w.merge.push(x.id);
							} else {
								w.merge = w.merge.filter((m) => m !== x.id);
							}
							if (w._auto) w.title = autoTitle(w);
							touch(true);
						},
					}), x.name));
			});
			const det = h('details', { class: 'aftn-more aftn-merge', open: w.merge.length > 0 }, h('summary', {}, T.mergeTitle + (w.merge.length ? ' (' + w.merge.length + ')' : '')), h('p', { class: 'aftn-hint' }, T.mergeHint), chips);
			box.append(det);
		}

		// Tipo de gráfico.
		const rec = (f && f.suggest) || [];
		const grid = h('div', { class: 'aftn-chart-pick', role: 'radiogroup', 'aria-label': T.chartType });
		chartsFor(w).forEach((c) => {
			const on = c === w.chart;
			grid.append(h('button', {
				type: 'button', role: 'radio', 'aria-checked': on ? 'true' : 'false', class: 'aftn-chart-opt' + (on ? ' is-on' : ''),
				title: cfg.charts[c] ? cfg.charts[c].desc : '', onclick: () => { setChart(w, c); touch(true); },
			}, icon(c), h('span', {}, chartName(c)), rec.includes(c) && rec[0] === c ? h('em', {}, T.suggested) : null));
		});
		box.append(row(T.chartType, grid));

		// Título.
		box.append(row(T.chartTitle, h('input', {
			type: 'text', value: w.title, oninput: (e) => {
				w.title = e.target.value; w._auto = false;
				const strong = box.parentNode && box.parentNode.querySelector('.aftn-wtitle strong');
				if (strong) strong.textContent = w.title || chartName(w.chart);
				touch(false);
			},
		})));

		// Comparar com (gráficos de cruzamento).
		if (matrix.includes(w.chart)) {
			const gopts = [['0', T.choose]].concat(supported.filter((x) => x.id !== w.field && !['core_title', 'core_description', 'geocoordinate'].includes(x.kind)).map((x) => [x.id, x.name]));
			box.append(row(T.compareWith, select(gopts, w.group, (v) => { w.group = Number(v); w.gbin = ''; if (fields[w.group] && fields[w.group].kind === 'date') w.gbin = 'decade'; if (w._auto) w.title = autoTitle(w); touch(true); }), T.compareHint));
			const g = fields[w.group];
			if (g && g.kind === 'date') box.append(row(T.groupBy + ' (' + g.name + ')', binSelect(w.gbin, (v) => { w.gbin = v; touch(false); })));
			if (g && g.hierarchical) box.append(checkRow(T.rootTerms + ' (' + g.name + ')', w.gbin === 'root', (on) => { w.gbin = on ? 'root' : ''; touch(false); }));
		}

		// Datas e hierarquias.
		if (f && f.kind === 'date' && !['card', 'geo'].includes(w.chart)) {
			box.append(row(T.groupBy, binSelect(w.bin, (v) => { w.bin = v; if (w._auto) w.title = autoTitle(w); touch(true); })));
		}
		if (f && f.hierarchical && w.chart !== 'card') {
			box.append(checkRow(T.rootTerms, w.bin === 'root', (on) => { w.bin = on ? 'root' : ''; touch(false); }));
		}

		// Tamanho.
		const sizes = h('div', { class: 'aftn-seg', role: 'radiogroup', 'aria-label': T.size });
		Object.entries(T.sizes).forEach(([k, label]) => {
			sizes.append(h('button', { type: 'button', role: 'radio', 'aria-checked': w.width === k ? 'true' : 'false', class: w.width === k ? 'is-on' : '', onclick: () => { w.width = k; touch(true); } }, label));
		});
		box.append(row(T.size, sizes));

		// Cores.
		box.append(colorBlock(w));

		// Mais opções.
		const more = h('details', { class: 'aftn-more' }, h('summary', {}, T.more));
		const inner = h('div', { class: 'aftn-more-grid' });
		if (w.chart === 'card' || (f && f.kind === 'numeric')) {
			const ops = Object.entries(T.ops).filter(([k]) => w.field || k === 'count');
			inner.append(row(T.calc, select(ops, w.op, (v) => { w.op = v; if (w._auto) w.title = autoTitle(w); touch(true); })));
		}
		if (w.chart !== 'card') {
			inner.append(row(T.sort, select(Object.entries(T.sorts), w.sort, (v) => { w.sort = v; touch(false); })));
			inner.append(row(T.limit, h('input', { type: 'number', min: '5', max: '100', value: w.limit, onchange: (e) => { w.limit = Math.max(5, Math.min(100, Number(e.target.value) || 15)); touch(false); } })));
			inner.append(row(T.height, select(Object.entries(T.heights), w.height, (v) => { w.height = v; touch(false); })));
		}

		// Recorte por valor.
		const lopts = [['0', T.onlyAll]].concat(supported.filter((x) => !['geocoordinate'].includes(x.kind)).map((x) => [x.id, x.name]));
		const lrow = h('div', { class: 'aftn-inline' },
			select(lopts, w.local, (v) => { w.local = Number(v); if (!w.local) w.local_value = ''; touch(true); }, { 'aria-label': T.onlyItems }));
		if (w.local) {
			lrow.append(h('span', {}, T.onlyValue), h('input', { type: 'text', value: w.local_value, 'aria-label': T.onlyValue, oninput: (e) => { w.local_value = e.target.value; touch(false); } }));
		}
		inner.append(row(T.onlyItems, lrow));

		// Coleção relacionada.
		if (f && f.kind === 'relationship' && !isGroup) {
			const copts = [['0', T.relatedNone]].concat(Object.entries(cfg.collections).map(([id, n]) => [id, n]));
			const rel = h('div', { class: 'aftn-inline' }, select(copts, w.target, (v) => { w.target = Number(v); w.target_field = 0; touch(true); }, { 'aria-label': T.related }));
			if (w.target) {
				const tf = h('select', { 'aria-label': T.relatedField, onchange: (e) => { w.target_field = Number(e.target.value); touch(false); } }, h('option', { value: '0' }, T.relatedTitle));
				rel.append(tf);
				targetFields(w.target).then((list) => {
					Object.entries(list).forEach(([id, n]) => { if (Number(id)) tf.append(h('option', { value: id, selected: Number(id) === w.target_field }, n)); });
				});
			}
			inner.append(row(T.related, rel, T.relatedHint));
		}
		more.append(inner);
		box.append(more);
		box.append(h('div', { class: 'aftn-weditor-foot' }, h('button', { type: 'button', class: 'button', onclick: () => { state.open = -1; renderSide(); } }, T.done)));
		return box;
	}

	const MULTI_ALWAYS = ['donut', 'tree', 'stack', 'network'];
	const NO_COLOR = ['table'];

	function swatches(current, onpick, withAuto) {
		const g = h('div', { class: 'aftn-swatch-row', role: 'radiogroup', 'aria-label': T.color });
		if (withAuto) {
			g.append(h('button', {
				type: 'button', role: 'radio', class: 'aftn-swatch aftn-swatch-auto' + (!current ? ' is-on' : ''), 'aria-checked': !current ? 'true' : 'false',
				title: T.autoColor, 'aria-label': T.autoColor, style: 'background:' + paletteColors()[0], onclick: () => onpick(''),
			}, 'A'));
		}
		paletteColors().forEach((c) => g.append(h('button', {
			type: 'button', role: 'radio', class: 'aftn-swatch' + (current === c ? ' is-on' : ''), 'aria-checked': current === c ? 'true' : 'false',
			title: c, 'aria-label': c, style: 'background:' + c, onclick: () => onpick(c),
		})));
		const custom = current && !paletteColors().includes(current);
		g.append(h('label', { class: 'aftn-swatch aftn-swatch-pick' + (custom ? ' is-on' : ''), title: T.otherColor, style: custom ? 'background:' + current : '' },
			h('input', { type: 'color', value: current || paletteColors()[0], 'aria-label': T.otherColor, onchange: (e) => onpick(e.target.value) }),
			custom ? '' : h('span', { class: 'dashicons dashicons-art', 'aria-hidden': 'true' })));
		return g;
	}

	function colorBlock(w) {
		const box = h('div', { class: 'aftn-frow aftn-color-block' }, h('label', { class: 'aftn-label' }, MULTI_ALWAYS.includes(w.chart) ? T.mainColor : T.color));
		if (NO_COLOR.includes(w.chart)) return h('div');
		box.append(swatches(w.color, (c) => { w.color = c; touch(true); }, true));
		if (['bar', 'column', 'line', 'cloud', 'fill'].includes(w.chart)) {
			box.append(checkRow(T.multi, !!w.multi, (on) => { w.multi = on; touch(true); }));
		}
		if (['column', 'line'].includes(w.chart)) {
			box.append(checkRow(T.labels, !!w.labels, (on) => { w.labels = on; touch(false); }));
		}
		if (w.chart === 'donut') {
			box.append(row(T.legend, seg(Object.entries(T.legends), w.legend || 'pct', (v) => { w.legend = v; touch(true); })));
		}
		if (w.chart !== 'card' && w.chart !== 'geo' && w.chart !== 'heat') {
			const n = Object.keys(w.cat_colors || {}).length;
			const holder = h('div', { class: 'aftn-catcolors' });
			const btn = h('button', { type: 'button', class: 'button button-small', onclick: () => loadCats(w, holder, btn) }, T.catColors + (n ? ' (' + n + ')' : ''));
			box.append(h('div', { class: 'aftn-frow' }, btn, holder));
		}
		return box;
	}

	function loadCats(w, holder, btn) {
		btn.disabled = true;
		holder.textContent = T.loading;
		const c = Object.assign({}, w); delete c._auto;
		const body = new URLSearchParams({ action: 'aftn_categories', _ajax_nonce: cfg.nonce, collection: cfg.collection.id, widget: JSON.stringify(c), source: JSON.stringify(sourceDef()) });
		fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body }).then((r) => r.json()).then((j) => {
			btn.remove();
			holder.textContent = '';
			const cats = (j && j.success && j.data) || [];
			if (!cats.length) { holder.textContent = T.noCats; return; }
			holder.append(h('p', { class: 'aftn-hint' }, T.catColorsHint));
			const list = h('div', { class: 'aftn-catlist' });
			const seq = [w.color || paletteColors()[0]].concat(paletteColors().filter((x) => x !== (w.color || paletteColors()[0])));
			cats.forEach((k, i) => {
				w.cat_colors = w.cat_colors || {};
				const own = w.cat_colors[k];
				const shown = own || (MULTI_ALWAYS.includes(w.chart) || w.multi ? seq[i % seq.length] : (w.color || paletteColors()[0]));
				const reset = h('button', { type: 'button', class: 'aftn-icon-btn', title: T.resetColor, 'aria-label': T.resetColor + ': ' + k, hidden: !own, onclick: () => { delete w.cat_colors[k]; reset.hidden = true; inp.value = shown; touch(false); } }, h('span', { class: 'dashicons dashicons-image-rotate' }));
				const inp = h('input', { type: 'color', value: shown, 'aria-label': k, onchange: (e) => { w.cat_colors[k] = e.target.value; reset.hidden = false; touch(false); } });
				list.append(h('div', { class: 'aftn-catrow' }, inp, h('span', { title: k }, k), reset));
			});
			holder.append(list);
		}).catch(() => { holder.textContent = T.previewError; btn.disabled = false; });
	}

	function binSelect(value, onchange) {
		return select(Object.entries(T.bins).sort((a, b) => ['year', 'decade', 'month', ''].indexOf(a[0]) - ['year', 'decade', 'month', ''].indexOf(b[0])), value === 'root' ? '' : value, onchange);
	}
	function checkRow(label, on, onchange) {
		return h('label', { class: 'aftn-check-row' }, h('input', { type: 'checkbox', checked: on, onchange: (e) => onchange(e.target.checked) }), label);
	}

	const tfCache = {};
	function targetFields(cid) {
		if (!tfCache[cid]) {
			const body = new URLSearchParams({ action: 'aftn_target_fields', _ajax_nonce: cfg.targetNonce, collection: cid });
			tfCache[cid] = fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body }).then((r) => r.json()).then((j) => (j.success ? j.data : {})).catch(() => ({}));
		}
		return tfCache[cid];
	}

	/* ---------- prévia ao vivo ---------- */
	let timer = null;
	let seq = 0;
	function sourceDef() {
		const p = state.panel;
		if (!isGroup) return null;
		return { source: p.source, collections: p.collections, taxonomy: p.taxonomy, mapping: p.mapping || {} };
	}
	function payload() {
		const p = state.panel;
		return Object.assign({
			collection: cfg.collection.id, title: p.title, description: p.description, filters: p.filters, crossfilter: !!p.crossfilter, style: p.style,
			widgets: p.widgets.map((w) => { const c = Object.assign({}, w); delete c._auto; return c; }),
		}, sourceDef() || {});
	}
	function schedulePreview() {
		clearTimeout(timer);
		previewState.textContent = T.updating;
		preview.classList.add('is-loading');
		timer = setTimeout(loadPreview, 500);
	}
	function loadPreview() {
		const my = ++seq;
		const body = new URLSearchParams({ action: 'aftn_preview', _ajax_nonce: cfg.nonce, panel: JSON.stringify(payload()) });
		fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body })
			.then((r) => r.json())
			.then((j) => {
				if (my !== seq) return;
				if (!j || !j.success) throw new Error();
				previewBody.innerHTML = j.data.html;
				previewState.textContent = '';
				preview.classList.remove('is-loading');
				wirePreview();
				if (window.aftnDashboardLayout) window.aftnDashboardLayout(previewBody);
			})
			.catch(() => {
				if (my !== seq) return;
				previewState.textContent = T.previewError;
				preview.classList.remove('is-loading');
			});
	}
	function wirePreview() {
		previewBody.querySelectorAll('a').forEach((a) => {
			a.addEventListener('click', (e) => e.preventDefault());
			a.setAttribute('tabindex', '-1');
		});
		previewBody.querySelectorAll('[data-aftn-widget]').forEach((art) => {
			const i = Number(art.dataset.aftnWidget);
			art.classList.toggle('is-selected', i === state.open);
			art.setAttribute('tabindex', '0');
			art.setAttribute('role', 'button');
			art.setAttribute('aria-label', T.edit + ': ' + (state.panel.widgets[i] ? state.panel.widgets[i].title : ''));
			const pick = () => {
				state.open = i;
				state.tab = 'charts';
				renderSide();
				const li = side.querySelector('.aftn-witem[data-index="' + i + '"]');
				if (li) li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
				previewBody.querySelectorAll('.is-selected').forEach((x) => x.classList.remove('is-selected'));
				art.classList.add('is-selected');
			};
			art.addEventListener('click', pick);
			art.addEventListener('keydown', (e) => { if (e.target === art && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); pick(); } });
			const w = state.panel.widgets[i];
			if (w) art.append(quickBar(w, i));
			// Arrastar o cartão na prévia para mudar a ordem.
			art.setAttribute('draggable', 'true');
			art.addEventListener('dragstart', (e) => {
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData('text/plain', String(i));
				art.classList.add('is-drag');
			});
			art.addEventListener('dragend', () => { art.classList.remove('is-drag'); previewBody.querySelectorAll('.is-over-before, .is-over-after').forEach((x) => x.classList.remove('is-over-before', 'is-over-after')); });
			art.addEventListener('dragover', (e) => {
				e.preventDefault();
				const r = art.getBoundingClientRect();
				const after = (e.clientX - r.left) > r.width / 2;
				art.classList.toggle('is-over-after', after);
				art.classList.toggle('is-over-before', !after);
			});
			art.addEventListener('dragleave', () => art.classList.remove('is-over-before', 'is-over-after'));
			art.addEventListener('drop', (e) => {
				e.preventDefault();
				const after = art.classList.contains('is-over-after');
				art.classList.remove('is-over-before', 'is-over-after');
				const from = Number(e.dataTransfer.getData('text/plain'));
				if (Number.isNaN(from)) return;
				let to = i + (after ? 1 : 0);
				if (from < to) to--;
				if (from === to) return;
				const ws = state.panel.widgets;
				const [it] = ws.splice(from, 1);
				ws.splice(to, 0, it);
				state.open = to;
				touch(true);
			});
		});
	}

	/* Barra rápida sobre cada gráfico da prévia: tipo, cor, tamanho. */
	function quickBar(w, i) {
		const stop = (fn) => (e) => { e.stopPropagation(); e.preventDefault(); fn(e); };
		const bar = h('div', { class: 'aftn-quick', role: 'toolbar', 'aria-label': T.quick + ': ' + w.title, onclick: (e) => e.stopPropagation() });
		const types = chartsFor(w).slice(0, w.field ? 5 : 1);
		if (types.length > 1) {
			const g = h('div', { class: 'aftn-quick-group' });
			types.forEach((c) => g.append(h('button', {
				type: 'button', class: 'aftn-quick-btn' + (c === w.chart ? ' is-on' : ''), title: chartName(c), 'aria-label': chartName(c), 'aria-pressed': c === w.chart ? 'true' : 'false',
				onclick: stop(() => { setChart(w, c); state.open = i; touch(true); }),
			}, icon(c))));
			g.append(h('button', { type: 'button', class: 'aftn-quick-btn', title: T.otherTypes, 'aria-label': T.otherTypes, onclick: stop(() => { state.open = i; state.tab = 'charts'; renderSide(); scrollToItem(i); }) }, h('span', { class: 'dashicons dashicons-ellipsis' })));
			bar.append(g);
		}
		if (!NO_COLOR.includes(w.chart)) {
			const pop = h('div', { class: 'aftn-quick-pop', hidden: true });
			pop.append(swatches(w.color, (c) => { w.color = c; touch(true); }, true));
			const dot = h('button', {
				type: 'button', class: 'aftn-quick-btn aftn-quick-color', title: T.color, 'aria-label': T.color, 'aria-expanded': 'false',
				onclick: stop(() => { pop.hidden = !pop.hidden; dot.setAttribute('aria-expanded', pop.hidden ? 'false' : 'true'); }),
			}, h('i', { style: 'background:' + (w.color || paletteColors()[0]) }));
			bar.append(h('div', { class: 'aftn-quick-group aftn-quick-colorwrap' }, dot, pop));
		}
		const moves = h('div', { class: 'aftn-quick-group' },
			h('button', { type: 'button', class: 'aftn-quick-btn', title: T.moveBefore, 'aria-label': T.moveBefore, disabled: i === 0, onclick: stop(() => move(i, -1)) }, h('span', { class: 'dashicons dashicons-arrow-left-alt2' })),
			h('button', { type: 'button', class: 'aftn-quick-btn', title: T.moveAfter, 'aria-label': T.moveAfter, disabled: i === state.panel.widgets.length - 1, onclick: stop(() => move(i, 1)) }, h('span', { class: 'dashicons dashicons-arrow-right-alt2' })));
		bar.append(moves);
		const sizes = h('div', { class: 'aftn-quick-group' });
		[['quarter', '¼'], ['third', '⅓'], ['half', '½'], ['wide', '⅔'], ['full', '1']].forEach(([k, l]) => sizes.append(h('button', {
			type: 'button', class: 'aftn-quick-btn aftn-quick-size' + (w.width === k ? ' is-on' : ''), title: T.sizes[k], 'aria-label': T.size + ': ' + T.sizes[k], 'aria-pressed': w.width === k ? 'true' : 'false',
			onclick: stop(() => { w.width = k; touch(true); }),
		}, l)));
		bar.append(sizes);
		bar.append(h('div', { class: 'aftn-quick-group' },
			h('button', { type: 'button', class: 'aftn-quick-btn', title: T.edit, 'aria-label': T.edit, onclick: stop(() => { state.open = i; state.tab = 'charts'; renderSide(); scrollToItem(i); }) }, h('span', { class: 'dashicons dashicons-edit' })),
			h('button', {
				type: 'button', class: 'aftn-quick-btn aftn-quick-danger', title: T.remove, 'aria-label': T.remove, onclick: stop(() => {
					if (!window.confirm(T.removeConfirm)) return;
					state.panel.widgets.splice(i, 1);
					if (state.open === i) state.open = -1; else if (state.open > i) state.open--;
					touch(true);
				}),
			}, h('span', { class: 'dashicons dashicons-trash' }))));
		return bar;
	}

	function scrollToItem(i) {
		const li = side.querySelector('.aftn-witem[data-index="' + i + '"]');
		if (li) li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
	}
	function focusPreview(i) {
		previewBody.querySelectorAll('[data-aftn-widget]').forEach((art) => {
			const on = Number(art.dataset.aftnWidget) === state.open;
			art.classList.toggle('is-selected', on);
			if (on && Number(art.dataset.aftnWidget) === i) art.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		});
	}

	/* ---------- assistente "Adicionar gráfico" ---------- */
	function openAssistant() {
		if (state.panel.widgets.length >= 30) { alert(T.maxWidgets); return; }
		const last = document.activeElement;
		const a = { step: 1, field: null, special: '', chart: '', w: null, q: '' };
		const dialog = h('div', { class: 'aftn-modal', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'aftn-modal-title' });
		const backdrop = h('div', { class: 'aftn-modal-backdrop', onclick: (e) => { if (e.target === backdrop) close(); } }, dialog);
		function close() { backdrop.remove(); document.removeEventListener('keydown', esc); if (last) last.focus(); }
		function esc(e) { if (e.key === 'Escape') close(); }
		document.addEventListener('keydown', esc);
		document.body.append(backdrop);

		function steps() {
			const ol = h('ol', { class: 'aftn-steps aftn-steps-small' });
			[T.step1, T.step2, T.step3].forEach((s, k) => ol.append(h('li', { class: k + 1 < a.step ? 'done' : (k + 1 === a.step ? 'current' : '') }, h('span', {}, k + 1), s)));
			return ol;
		}
		function frame(title, hint, body, foot) {
			dialog.innerHTML = '';
			dialog.append(
				h('div', { class: 'aftn-modal-head' }, h('h2', { id: 'aftn-modal-title' }, T.assistant), h('button', { type: 'button', class: 'aftn-icon-btn', 'aria-label': T.close, onclick: close }, h('span', { class: 'dashicons dashicons-no-alt' }))),
				steps(),
				h('div', { class: 'aftn-modal-body' }, h('h3', {}, title), hint ? h('p', { class: 'aftn-hint' }, hint) : null, body),
				h('div', { class: 'aftn-modal-foot' }, foot));
		}

		function step1() {
			a.step = 1;
			const list = h('div', { class: 'aftn-field-list', role: 'listbox', 'aria-label': T.step1 });
			const search = h('input', { type: 'search', class: 'aftn-field-search', placeholder: T.search, 'aria-label': T.search, value: a.q, oninput: (e) => { a.q = e.target.value; fill(); } });
			function card(name, meta, note, iconChart, disabled, onpick) {
				return h('button', { type: 'button', role: 'option', class: 'aftn-field-card' + (disabled ? ' is-disabled' : ''), disabled, onclick: onpick },
					icon(iconChart), h('span', { class: 'aftn-field-text' }, h('strong', {}, name), h('small', {}, meta), note ? h('em', {}, note) : null));
			}
			function fill() {
				list.innerHTML = '';
				const q = lower(a.q.trim());
				if (!q) {
					list.append(card(T.totalItems, fmt.format(cfg.collection.total) + ' ' + T.items, '', 'card', false, () => { a.special = 'total'; a.field = null; a.chart = 'card'; step3(); }));
					list.append(card(T.fillAll, cfg.charts.fill.desc, '', 'fill', false, () => { a.special = 'fill'; a.field = null; a.chart = 'fill'; step3(); }));
				}
				cfg.fields.filter((f) => !q || lower(f.name).includes(q)).forEach((f) => {
					let meta = f.supported ? f.kind_label + ' · ' + fmt.format(f.distinct) + ' ' + T.values + ' · ' + f.pct + '% ' + T.filled : f.kind_label + ' · ' + T.notSupported;
					if (isGroup && f.coverage) meta += ' · ' + sprintf(T.coverage, f.coverage, groupCount());
					list.append(card(f.name, meta, f.note, (f.suggest && f.suggest[0]) || 'table', !f.supported, () => { a.special = ''; a.field = f; step2(); }));
				});
			}
			fill();
			frame(T.step1, T.step1Hint, h('div', {}, search, list), [h('button', { type: 'button', class: 'button', onclick: close }, T.cancel)]);
			search.focus();
		}

		function step2() {
			a.step = 2;
			const f = a.field;
			const rec = (f.suggest || []).slice(0, 3);
			const others = Object.keys(cfg.charts).filter((c) => c !== 'fill' && !rec.includes(c) && (c !== 'geo' || f.kind === 'geocoordinate'));
			const big = h('div', { class: 'aftn-rec-grid' });
			rec.forEach((c, k) => big.append(h('button', { type: 'button', class: 'aftn-rec' + (k === 0 ? ' is-first' : ''), onclick: () => { a.chart = c; step3(); } },
				k === 0 ? h('span', { class: 'aftn-badge' }, T.recommended) : null, icon(c), h('strong', {}, chartName(c)), h('span', {}, cfg.charts[c].desc))));
			const small = h('div', { class: 'aftn-chart-pick' });
			others.forEach((c) => small.append(h('button', { type: 'button', class: 'aftn-chart-opt', title: cfg.charts[c].desc, onclick: () => { a.chart = c; step3(); } }, icon(c), h('span', {}, chartName(c)))));
			frame(T.step2 + ' — ' + f.name, T.step2Hint, h('div', {}, big, h('h4', {}, T.otherTypes), small),
				[h('button', { type: 'button', class: 'button', onclick: step1 }, '← ' + T.back)]);
			const first = big.querySelector('button');
			if (first) first.focus();
		}

		function step3() {
			a.step = 3;
			const w = a.special === 'fill' ? newWidget(0, 'fill') : (a.special === 'total' ? newWidget(0, 'card') : newWidget(a.field.id, a.chart));
			a.w = w;
			const body = h('div', { class: 'aftn-step3' });
			const title = h('input', { type: 'text', value: w.title, oninput: (e) => { w.title = e.target.value; w._auto = false; } });
			body.append(row(T.chartTitle, title));
			if (matrix.includes(w.chart)) {
				const gopts = [['0', T.choose]].concat(supported.filter((x) => x.id !== w.field && !['core_title', 'core_description', 'geocoordinate'].includes(x.kind)).map((x) => [x.id, x.name]));
				body.append(row(T.compareWith, select(gopts, w.group, (v) => { w.group = Number(v); if (w._auto) { w.title = autoTitle(w); title.value = w.title; } }), T.compareHint));
			}
			const f = a.field;
			if (f && f.kind === 'date' && !['card', 'geo'].includes(w.chart)) {
				body.append(row(T.groupBy, binSelect(w.bin, (v) => { w.bin = v; if (w._auto) { w.title = autoTitle(w); title.value = w.title; } })));
			}
			const sizes = h('div', { class: 'aftn-seg', role: 'radiogroup', 'aria-label': T.size });
			const paint = () => sizes.querySelectorAll('button').forEach((b) => { const on = b.dataset.k === w.width; b.classList.toggle('is-on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
			Object.entries(T.sizes).forEach(([k, label]) => sizes.append(h('button', { type: 'button', role: 'radio', 'data-k': k, onclick: () => { w.width = k; paint(); } }, label)));
			paint();
			body.append(row(T.size, sizes));
			const back = a.special ? step1 : step2;
			frame(T.step3, '', body, [
				h('button', { type: 'button', class: 'button', onclick: back }, '← ' + T.back),
				h('button', {
					type: 'button', class: 'button aftn-primary', onclick: () => {
						if (matrix.includes(w.chart) && !w.group) { alert(T.needCompare); return; }
						state.panel.widgets.push(w);
						state.open = state.panel.widgets.length - 1;
						state.highlight = state.open;
						close();
						touch(true);
						setTimeout(() => { state.highlight = -1; }, 1500);
					},
				}, T.addToPanel),
			]);
			title.focus();
			title.select();
		}
		step1();
	}

	/* ---------- salvar ---------- */
	function save() {
		const p = state.panel;
		if (!String(p.title || '').trim()) { alert(T.needTitle); titleInput.focus(); return; }
		if (!p.widgets.length) { alert(T.needWidget); return; }
		const bad = p.widgets.findIndex((w) => matrix.includes(w.chart) && !w.group);
		if (bad >= 0) { state.open = bad; renderSide(); alert(T.needCompare); return; }
		state.saving = true;
		saveBtn.disabled = true;
		updateStatus();
		document.getElementById('aftn-panel-json').value = JSON.stringify(payload());
		state.dirty = false;
		document.getElementById('aftn-builder-form').submit();
	}

	window.addEventListener('beforeunload', (e) => {
		if (state.dirty && !state.saving) { e.preventDefault(); e.returnValue = T.leave; return T.leave; }
		return undefined;
	});

	if (!cfg.id && state.panel.widgets.length > 1) {
		organize();
		state.dirty = true;
	}
	updateStatus();
	renderSide();
	loadPreview();
	if (!state.panel.widgets.length) openAssistant();
}());
