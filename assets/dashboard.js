/* RepoLens – Analytics for Tainacan — painel público: impressão, filtro por clique e PNG. */
(function () {
	'use strict';

	/* Layout "encaixar": cada cartão ocupa linhas finas de 4px na grade,
	   conforme a própria altura, e sobe para o espaço livre abaixo do
	   vizinho mais baixo. A ordem dos cartões não muda. */
	const ROW = 4;
	function masonry(d) {
		const grid = d.querySelector('.aftn-grid');
		if (!grid) return;
		const panels = Array.from(grid.children).filter((p) => p.classList.contains('aftn-panel'));
		const apply = () => {
			const on = d.classList.contains('aftn-layout-masonry') && getComputedStyle(grid).display === 'grid';
			grid.classList.toggle('aftn-masonry-on', on);
			panels.forEach((p) => {
				if (!on) { p.style.gridRowEnd = ''; return; }
				const gap = parseFloat(getComputedStyle(p).marginBottom) || 0;
				p.style.gridRowEnd = 'span ' + Math.max(1, Math.ceil((p.getBoundingClientRect().height + gap) / ROW));
			});
		};
		apply();
		if (d.aftnLayoutObserver) d.aftnLayoutObserver.disconnect();
		if ('ResizeObserver' in window) {
			let frame = 0;
			const ro = new ResizeObserver(() => { cancelAnimationFrame(frame); frame = requestAnimationFrame(apply); });
			panels.forEach((p) => ro.observe(p));
			ro.observe(grid);
			d.aftnLayoutObserver = ro;
		} else {
			window.addEventListener('resize', apply);
		}
		grid.querySelectorAll('img').forEach((im) => im.addEventListener('load', apply));
	}
	window.aftnDashboardLayout = (root) => (root || document).querySelectorAll('.aftn-dashboard').forEach(masonry);

	document.addEventListener('DOMContentLoaded', () => {
	const t = window.aftnDashboard || {};

	document.querySelectorAll('.aftn-dashboard').forEach((d) => {
		masonry(d);
		const print = d.querySelector('.aftn-print');
		if (print) {
			print.addEventListener('click', () => {
				document.body.classList.add('aftn-printing');
				d.classList.add('aftn-print-selected');
				try {
					window.print();
				} finally {
					document.body.classList.remove('aftn-printing');
					d.classList.remove('aftn-print-selected');
				}
			});
		}

		d.querySelectorAll('.aftn-panel').forEach((p) => {
			// Clique nas categorias do gráfico usa os links de filtro do cartão.
			const links = new Map(Array.from(p.querySelectorAll('.aftn-click-filter a')).map((a) => [a.dataset.category, a.href]));
			p.querySelectorAll('[data-aftn-category]').forEach((el) => {
				const url = links.get(el.dataset.aftnCategory);
				if (!url) return;
				el.setAttribute('role', 'link');
				el.setAttribute('tabindex', '0');
				el.setAttribute('aria-label', (t.filterBy || 'Filtrar por') + ' ' + el.dataset.aftnCategory);
				el.addEventListener('click', () => location.assign(url));
				el.addEventListener('keydown', (e) => {
					if (e.key === 'Enter' || e.key === ' ') {
						e.preventDefault();
						location.assign(url);
					}
				});
			});

			// Exportação PNG dos gráficos em SVG.
			const svg = p.querySelector('svg.aftn-series');
			if (!svg || d.dataset.aftnPng === '0') return;
			const b = document.createElement('button');
			b.type = 'button';
			b.className = 'aftn-png';
			b.textContent = t.png || 'Baixar gráfico PNG';
			p.append(b);
			b.addEventListener('click', () => {
				const vb = svg.viewBox.baseVal;
				if (!vb.width || !vb.height) return;
				const clone = svg.cloneNode(true);
				clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
				clone.setAttribute('width', vb.width);
				clone.setAttribute('height', vb.height);
				clone.setAttribute('fill', '#526174');
				clone.style.fontFamily = 'Arial, sans-serif';
				const blob = new Blob([new XMLSerializer().serializeToString(clone)], { type: 'image/svg+xml;charset=utf-8' });
				const url = URL.createObjectURL(blob);
				const im = new Image();
				im.onload = () => {
					try {
						const canvas = document.createElement('canvas');
						const scale = Math.min(2, 3500 / Math.max(vb.width, vb.height));
						canvas.width = Math.ceil(vb.width * scale);
						canvas.height = Math.ceil(vb.height * scale);
						const ctx = canvas.getContext('2d');
						ctx.fillStyle = '#ffffff';
						ctx.fillRect(0, 0, canvas.width, canvas.height);
						ctx.drawImage(im, 0, 0, canvas.width, canvas.height);
						canvas.toBlob((data) => {
							if (!data) return;
							const a = document.createElement('a');
							a.href = URL.createObjectURL(data);
							a.download = 'tainacan-grafico.png';
							a.click();
							setTimeout(() => URL.revokeObjectURL(a.href), 1000);
						}, 'image/png');
					} finally {
						URL.revokeObjectURL(url);
					}
				};
				im.onerror = () => {
					URL.revokeObjectURL(url);
					window.alert(t.pngError || 'Não foi possível exportar este gráfico.');
				};
				im.src = url;
			});
		});
	});
});
}());
