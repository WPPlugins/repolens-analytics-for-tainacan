/* RepoLens – Analytics for Tainacan — contagem local de acessos (sem cookies, sem IP gravado). */
(function () {
	'use strict';
	var cfg = window.aftnTracker;
	if (!cfg || !window.fetch || navigator.webdriver || navigator.doNotTrack === '1' || window.doNotTrack === '1') {
		return;
	}
	var id = parseInt(cfg.id, 10) || 0;
	function send(path, data) {
		fetch(cfg.base + path, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: true,
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(data)
		}).catch(function () {});
	}
	function event(name, label) {
		send('event', { id: id, event: name, label: label });
	}
	send('view', { id: id });
	var ua = navigator.userAgent;
	event('device', /Tablet|iPad/i.test(ua) ? 'Tablet' : (/Mobile|Android/i.test(ua) ? 'Celular' : 'Computador'));
	var source = 'Direto';
	try {
		if (document.referrer) {
			var host = new URL(document.referrer).hostname;
			source = host === location.hostname ? 'Interno' : (/google|bing|duckduckgo/i.test(host) ? 'Busca' : (/facebook|instagram|linkedin|twitter/i.test(host) ? 'Social' : 'Outros sites'));
		}
	} catch (e) {}
	event('source', source);
	if (String(cfg.search) === '1') {
		event('search', 'Busca realizada');
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a[href]') : null;
		if (!a) {
			return;
		}
		try {
			var u = new URL(a.href);
			if (u.origin === location.origin && (/\.(pdf|zip|docx?|xlsx?|pptx?|csv|mp4|mp3)$/i.test(u.pathname) || a.hasAttribute('download'))) {
				event('download', 'Arquivo');
			}
		} catch (err) {}
	}, true);
}());
