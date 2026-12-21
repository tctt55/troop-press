/**
 * Troop meeting planner ([trp_meeting_planner]). Data comes from the page
 * (modules/planner/planner.php); changes are saved to admin-ajax a moment
 * after each edit (includes/planner.php).
 */
(function () {
	'use strict';

	var root = document.querySelector('[data-tp-planner]');
	var src = root && root.querySelector('[data-tp-data]');
	if (!root || !src) {
		return;
	}
	var D = JSON.parse(src.textContent || '{}');
	var meetings = D.meetings || [];
	var modules = D.modules || [];
	var edit = !!D.edit;
	var sel = pickStart();
	var drag = null;
	var timer = null;
	var saving = false;
	var again = false;
	var note = '';
	var panel = ''; // '', 'modules', 'links', 'settings'
	var draft = null; // Modules being edited.
	var showPast = false;

	var IN = '\u00a0\u00a0\u00a0';

	/* ----- Helpers ----- */

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function br(s) {
		return esc(s).replace(/\n/g, '<br>');
	}
	function pickStart() {
		for (var i = 0; i < meetings.length; i++) {
			if (!meetings[i].past) {
				return i;
			}
		}
		return Math.max(0, meetings.length - 1);
	}
	function cur() {
		return meetings[sel];
	}
	function mod(id) {
		for (var i = 0; i < modules.length; i++) {
			if (modules[i].id === id) {
				return modules[i];
			}
		}
		return null;
	}
	function startMin() {
		var p = String(D.start || '19:00').split(':');
		return (parseInt(p[0], 10) || 0) * 60 + (parseInt(p[1], 10) || 0);
	}
	function clock(min, ampm) {
		var t = startMin() + min;
		var h = Math.floor(t / 60) % 24;
		var m = t % 60;
		var h12 = h % 12 === 0 ? 12 : h % 12;
		return h12 + ':' + (m < 10 ? '0' : '') + m + (ampm ? (h < 12 ? ' am' : ' pm') : '');
	}
	function used(m) {
		var t = 0;
		(m.items || []).forEach(function (it) {
			t += it.minutes;
		});
		return t;
	}
	function status(m) {
		if (m.status === 'ready') {
			return 'ready';
		}
		return (m.items && m.items.length) || m.theme ? 'draft' : 'open';
	}
	// Run by choices: the meeting's own list (people in each position on its
	// date); now: today's list (module library and editor).
	function runGroups(now) {
		var sets = D.runSets || [];
		var m = cur();
		return sets[now || !m ? D.runNow : m.runSet] || [];
	}
	function runLabel(value, now) {
		var out = '';
		runGroups(now).forEach(function (g) {
			g.opts.forEach(function (o) {
				if (o.value === value) {
					out = o.text;
				}
			});
		});
		return out;
	}
	function runOptions(value, fallback, now) {
		var h = '<option value="">' + esc('—') + '</option>';
		var found = value === '';
		var groups = '';
		runGroups(now).forEach(function (g) {
			groups += '<optgroup label="' + esc(g.label) + '">';
			g.opts.forEach(function (o) {
				var on = o.value === value;
				found = found || on;
				groups += '<option value="' + esc(o.value) + '"' + (on ? ' selected' : '') + '>' + esc(new Array(o.depth + 1).join(IN) + o.text) + '</option>';
			});
			groups += '</optgroup>';
		});
		if (!found) {
			// Someone no longer in the position, or text from an old plan.
			h += '<option value="' + esc(value) + '" selected>' + esc(fallback || value.replace(/^t:/, '')) + '</option>';
		}
		return h + groups;
	}
	function icon(name) {
		var paths = {
			up: '<path d="M18 15l-6-6-6 6"/>',
			down: '<path d="M6 9l6 6 6-6"/>',
			x: '<path d="M18 6L6 18M6 6l12 12"/>',
			print: '<path d="M6 9V3h12v6"/><rect x="6" y="14" width="12" height="7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>'
		};
		return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths[name] + '</svg>';
	}
	var GRIP = '<svg class="tp-grip" width="14" height="22" viewBox="0 0 14 22" aria-hidden="true"><circle cx="4" cy="5" r="1.8"/><circle cx="10" cy="5" r="1.8"/><circle cx="4" cy="11" r="1.8"/><circle cx="10" cy="11" r="1.8"/><circle cx="4" cy="17" r="1.8"/><circle cx="10" cy="17" r="1.8"/></svg>';

	function post(action, fields) {
		var body = new FormData();
		body.append('action', action);
		body.append('csrf', D.csrf || '');
		Object.keys(fields).forEach(function (k) {
			body.append(k, fields[k]);
		});
		return fetch(D.ajax, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true })
			.then(function (r) {
				return r.json().catch(function () {
					return { success: false, data: {} };
				});
			})
			.catch(function () {
				return { success: false, data: { message: 'Not saved: no connection. It will try again with your next change.' } };
			});
	}

	/* ----- Saving ----- */

	function changed() {
		if (!edit) {
			return;
		}
		cur().dirty = true;
		note = 'Saving…';
		paintNote();
		clearTimeout(timer);
		timer = setTimeout(saveAll, 800);
	}
	function saveAll() {
		clearTimeout(timer);
		if (saving) {
			again = true;
			return;
		}
		var m = null;
		for (var i = 0; i < meetings.length; i++) {
			if (meetings[i].dirty) {
				m = meetings[i];
				break;
			}
		}
		if (!m) {
			return;
		}
		m.dirty = false;
		saving = true;
		post('trp_planner_save', {
			date: m.date,
			theme: m.theme || '',
			status: m.status === 'ready' ? 'ready' : 'draft',
			items: JSON.stringify((m.items || []).map(function (it) {
				return { module: it.module, minutes: it.minutes, details: it.details, run: it.run };
			}))
		}).then(function (r) {
			saving = false;
			if (r && r.success) {
				m.changed = r.data.changed || m.changed;
				note = 'Saved';
			} else {
				m.dirty = true;
				note = (r && r.data && r.data.message) || 'Not saved. Please try again.';
			}
			if (m === cur()) {
				paintNote();
			}
			if (again || meetings.some(function (x) {
				return x.dirty;
			}) && r && r.success) {
				again = false;
				saveAll();
			}
		});
	}
	window.addEventListener('pagehide', function () {
		if (meetings.some(function (x) {
			return x.dirty;
		})) {
			saveAll();
		}
	});

	/* ----- Drawing ----- */

	function paintNote() {
		var el = root.querySelector('[data-tp-note]');
		if (el) {
			var m = cur();
			el.textContent = note || (m && m.changed ? 'Last changed by ' + m.changed : '');
		}
	}

	function drawList() {
		var h = '<div class="tp-col-h">Troop meetings</div><div class="tp-col-sub">' + esc(D.listNote || '') + '</div>';
		if (!meetings.length) {
			h += '<p class="tp-muted">No meetings found.</p>';
		}
		// Past meetings fold away under "Earlier meetings" (open while one of them is picked).
		var past = meetings.filter(function (m) {
			return m.past;
		}).length;
		var open = showPast || (cur() && cur().past);
		var term = '';
		if (past) {
			h += '<button type="button" class="tp-link tp-earlier" data-act="earlier" aria-expanded="' + !!open + '">' +
				(open ? 'Hide earlier meetings' : 'Earlier meetings (' + past + ')') + '</button>';
		}
		meetings.forEach(function (m, i) {
			if (m.past && !open) {
				return;
			}
			if (m.term && m.term !== term) {
				term = m.term;
				h += '<div class="tp-term">' + esc(term) + '</div>';
			}
			var st = status(m);
			h += '<button type="button" class="tp-meet' + (i === sel ? ' is-on' : '') + (m.past ? ' is-past' : '') + '" data-act="pick" data-i="' + i + '">' +
				'<span class="tp-meet-t"><span class="tp-meet-d">' + esc(m.label) + '</span><span class="tp-meet-th">' + esc(m.theme || (st === 'open' ? 'Not planned' : 'No theme yet')) + '</span></span>' +
				'<span class="tp-pill tp-pill-' + st + '">' + (st === 'ready' ? 'Ready' : st === 'draft' ? 'Draft' : 'Open') + '</span></button>';
		});
		return h;
	}

	function drawPlan() {
		var m = cur();
		if (!m) {
			return '<div class="tp-card"><p>No meetings to plan yet.</p></div>';
		}
		var total = D.minutes || 60;
		var u = used(m);
		var over = u > total;
		var ready = m.status === 'ready';
		var h = '<div class="tp-card tp-head">' +
			'<div class="tp-head-top"><div class="tp-head-t"><div class="tp-col-h">Meeting plan</div><h1>' + esc(m.long) + '</h1>' +
			'<div class="tp-sub">' + esc(clock(0) + '–' + clock(total, true)) + (D.place ? ' · ' + esc(D.place) : '') + '</div></div>' +
			'<div class="tp-head-btns">' +
			(edit ? '<button type="button" class="tp-btn' + (ready ? ' tp-btn-ready' : '') + '" data-act="ready" aria-pressed="' + ready + '">' + (ready ? 'Ready ✓' : 'Mark ready') + '</button>' : '') +
			'<button type="button" class="tp-btn" data-act="print">' + icon('print') + ' Print plan</button></div></div>' +
			'<div class="tp-head-row">' +
			(edit
				? '<label class="tp-theme">Theme<input type="text" data-act="theme" maxlength="150" value="' + esc(m.theme) + '" placeholder="e.g. Winter camping prep"></label>'
				: '<div class="tp-theme">Theme<div class="tp-theme-v">' + esc(m.theme || '—') + '</div></div>') +
			'<div class="tp-bar"><div class="tp-bar-l"><span>Time planned</span><span class="' + (over ? 'tp-over' : '') + '">' + u + ' of ' + total + ' min' + (over ? ' · ' + (u - total) + ' over' : '') + '</span></div>' +
			'<div class="tp-bar-t"><div class="tp-bar-f' + (over ? ' tp-bar-over' : '') + '" style="width:' + Math.min(100, Math.round(u / total * 100)) + '%"></div></div></div></div>' +
			'<div class="tp-note" data-tp-note aria-live="polite"></div></div>';

		var t = 0;
		if (m.items.length) {
			h += '<div class="tp-rows">';
			m.items.forEach(function (it, i) {
				var md = mod(it.module);
				var name = md ? md.name : it.name;
				var color = md ? md.color : it.color;
				var start = clock(t);
				t += it.minutes;
				h += '<div class="tp-row" data-row="' + i + '">' +
					'<div class="tp-when">' + (edit ? '<span class="tp-handle" data-grip title="Drag to move">' + GRIP + '</span>' : '') +
					'<div class="tp-time"><span class="tp-start">' + esc(start) + '</span><span class="tp-min">' + it.minutes + ' min</span>' +
					(edit ? '<span class="tp-pm"><button type="button" data-act="minus" data-i="' + i + '" aria-label="5 minutes less">−</button><button type="button" data-act="plus" data-i="' + i + '" aria-label="5 minutes more">+</button></span>' : '') +
					'</div></div>' +
					'<div class="tp-what"><div class="tp-name"><span class="tp-dot" style="background:' + esc(color) + '"></span>' + esc(name) + '</div>' +
					(edit
						? '<textarea rows="2" aria-label="Details for ' + esc(name) + '" data-act="details" data-i="' + i + '" maxlength="1000">' + esc(it.details) + '</textarea>'
						: '<div class="tp-details">' + br(it.details) + '</div>') +
					'</div>' +
					(edit
						? '<label class="tp-run">Run by<select data-act="run" data-i="' + i + '">' + runOptions(it.run, it.runLabel) + '</select></label>'
						: '<div class="tp-run">Run by<div class="tp-run-v">' + esc(runLabel(it.run) || it.runLabel || '—') + '</div></div>') +
					(edit ? '<div class="tp-acts"><button type="button" data-act="up" data-i="' + i + '" aria-label="Move up"' + (i ? '' : ' disabled') + '>' + icon('up') + '</button>' +
						'<button type="button" data-act="down" data-i="' + i + '" aria-label="Move down"' + (i < m.items.length - 1 ? '' : ' disabled') + '>' + icon('down') + '</button>' +
						'<button type="button" class="tp-del" data-act="remove" data-i="' + i + '" aria-label="Remove ' + esc(name) + '">' + icon('x') + '</button></div>' : '') +
					'</div>';
			});
			h += '<div class="tp-end"><span><strong>' + esc(clock(u, true)) + '</strong> · meeting ends</span><span>' +
				(over ? (u - total) + ' min past ' + esc(clock(total, true)) : (total - u) + ' min to spare') + '</span></div></div>';
		}
		if (edit) {
			var prev = previous();
			h += '<div class="tp-drop" data-drop>' +
				(m.items.length ? '' : '<div class="tp-drop-h">Nothing planned yet</div>') +
				'<span>Drag a module here, or click one to add it to the end.</span>' +
				(!m.items.length && prev ? '<button type="button" class="tp-btn tp-btn-primary" data-act="copy">Copy the ' + esc(prev.label) + ' plan</button>' : '') +
				'</div>';
		} else if (!m.items.length) {
			h += '<div class="tp-drop"><div class="tp-drop-h">Nothing planned yet</div></div>';
		}
		return h;
	}

	function previous() {
		for (var j = sel - 1; j >= 0; j--) {
			if (meetings[j].items && meetings[j].items.length) {
				return meetings[j];
			}
		}
		return null;
	}

	function drawLibrary() {
		var h = '<div class="tp-col-h">Modules</div><div class="tp-col-sub">Drag into the plan, or click to add</div>';
		modules.forEach(function (md) {
			if (!md.active) {
				return;
			}
			var who = runLabel(md.run, true) || md.runLabel;
			h += '<button type="button" class="tp-lib" draggable="true" data-act="add" data-mod="' + md.id + '">' +
				'<span class="tp-lib-c" style="background:' + esc(md.color) + '"></span>' +
				'<span class="tp-lib-t"><span class="tp-lib-n">' + esc(md.name) + '</span><span class="tp-lib-m">' + md.minutes + ' min' + (who ? ' · ' + esc(who.replace(/^\s+/, '')) : '') + '</span></span>' +
				'<span class="tp-lib-p" aria-hidden="true">+</span></button>';
		});
		if (D.manage) {
			h += '<div class="tp-manage"><button type="button" class="tp-link" data-act="panel" data-p="modules">Edit modules</button>' +
				'<button type="button" class="tp-link" data-act="panel" data-p="links">Planner links</button>' +
				'<button type="button" class="tp-link" data-act="panel" data-p="settings">Settings</button></div>';
		}
		return h;
	}

	function drawWho() {
		if (!edit) {
			return '<div class="tp-who">You can view these plans. ' + 'Planning is done by the SPL, ASPLs and leaders.</div>';
		}
		return '<div class="tp-who">Planning as <strong>' + esc(D.who) + '</strong>' + (D.byLink ? ' · with your planner link (no sign-in needed on this device)' : '') + '</div>';
	}

	function drawPrint() {
		var m = cur();
		if (!m) {
			return '';
		}
		var t = 0;
		var h = '<div class="tp-print"><h2>' + esc(D.unit) + ' · ' + esc(m.long) + '</h2>' +
			'<p>' + esc(clock(0) + '–' + clock(D.minutes || 60, true)) + (D.place ? ' · ' + esc(D.place) : '') + (m.theme ? ' · Theme: ' + esc(m.theme) : '') + '</p>' +
			'<table><thead><tr><th>Time</th><th>Activity</th><th>Details</th><th>Run by</th><th>Min</th></tr></thead><tbody>';
		m.items.forEach(function (it) {
			var md = mod(it.module);
			h += '<tr><td>' + esc(clock(t)) + '</td><td>' + esc(md ? md.name : it.name) + '</td><td>' + br(it.details) + '</td><td>' + esc((runLabel(it.run) || it.runLabel || '').replace(/^\s+/, '')) + '</td><td>' + it.minutes + '</td></tr>';
			t += it.minutes;
		});
		return h + '</tbody></table><p>Ends ' + esc(clock(t, true)) + '</p></div>';
	}

	function drawPanel() {
		if (!panel) {
			return '';
		}
		var h = '<div class="tp-overlay" data-act="close-bg"><div class="tp-panel" role="dialog" aria-modal="true" aria-labelledby="tp-panel-h">';
		if (panel === 'modules') {
			h += '<h2 id="tp-panel-h">Edit modules</h2><p class="tp-muted">These are the blocks you plan meetings with. The minutes, details and Run by are what each one starts with. Removing a module keeps it in plans that already use it.</p>';
			draft.forEach(function (md, i) {
				h += '<div class="tp-ed">' +
					'<label>Name<input type="text" data-ed="name" data-i="' + i + '" maxlength="80" value="' + esc(md.name) + '"></label>' +
					'<label class="tp-ed-s">Colour<input type="color" data-ed="color" data-i="' + i + '" value="' + esc(md.color) + '"></label>' +
					'<label class="tp-ed-s">Minutes<input type="number" min="1" max="180" data-ed="minutes" data-i="' + i + '" value="' + md.minutes + '"></label>' +
					'<label>Run by<select data-ed="run" data-i="' + i + '">' + runOptions(md.run, md.runLabel, true) + '</select></label>' +
					'<label class="tp-ed-w">Details<textarea rows="2" data-ed="details" data-i="' + i + '" maxlength="1000">' + esc(md.details) + '</textarea></label>' +
					'<div class="tp-acts"><button type="button" data-act="ed-up" data-i="' + i + '" aria-label="Move up"' + (i ? '' : ' disabled') + '>' + icon('up') + '</button>' +
					'<button type="button" data-act="ed-down" data-i="' + i + '" aria-label="Move down"' + (i < draft.length - 1 ? '' : ' disabled') + '>' + icon('down') + '</button>' +
					'<button type="button" class="tp-del" data-act="ed-del" data-i="' + i + '" aria-label="Remove">' + icon('x') + '</button></div></div>';
			});
			h += '<p><button type="button" class="tp-btn" data-act="ed-add">+ Add a module</button></p>';
			h += '<div class="tp-panel-btns"><button type="button" class="tp-btn tp-btn-primary" data-act="ed-save">Save modules</button><button type="button" class="tp-btn" data-act="close">Cancel</button><span class="tp-panel-msg" data-tp-msg></span></div>';
		} else if (panel === 'links') {
			h += '<h2 id="tp-panel-h">Planner links</h2><p class="tp-muted">A planner link lets a scout plan meetings here without signing in. It goes to their unit email address, works only while they hold the position, and stops when a new one is sent or you turn it off.</p>';
			if (!(D.people || []).length) {
				h += '<p>Nobody holds a planner position right now (see Settings).</p>';
			} else {
				h += '<table class="tp-table"><thead><tr><th>Scout</th><th>Sent to</th><th>Link</th><th></th></tr></thead><tbody>';
				D.people.forEach(function (p) {
					h += '<tr><td><strong>' + esc(p.name) + '</strong><br><span class="tp-muted">' + esc(p.positions.join(', ')) + '</span></td>' +
						'<td>' + (p.email ? esc(p.email) : '<span class="tp-over">No unit email</span>') + '</td>' +
						'<td>' + (p.sent ? 'Sent ' + esc(p.sent) + (p.used ? '<br><span class="tp-muted">Opened ' + esc(p.used) + '</span>' : '') : '<span class="tp-muted">None</span>') + '</td>' +
						'<td class="tp-nowrap"><button type="button" class="tp-btn" data-act="link-send" data-r="' + p.roster_id + '"' + (p.email ? '' : ' disabled') + '>' + (p.sent ? 'Send a new link' : 'Send link') + '</button>' +
						(p.sent ? ' <button type="button" class="tp-btn" data-act="link-off" data-r="' + p.roster_id + '">Turn off</button>' : '') + '</td></tr>';
				});
				h += '</tbody></table>';
			}
			h += '<div class="tp-panel-btns"><button type="button" class="tp-btn" data-act="close">Close</button><span class="tp-panel-msg" data-tp-msg></span></div>';
		} else if (panel === 'settings') {
			var s = D.settings || {};
			var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
			h += '<h2 id="tp-panel-h">Planner settings</h2>' +
				'<div class="tp-form"><label>Meetings are calendar events with this in the title<input type="text" data-set="title_word" value="' + esc(s.title_word) + '"></label>' +
				'<p class="tp-muted">From the Google Calendar address on TroopPress > Join Page > Calendar. With no calendar, or nothing found, every:</p>' +
				'<label>Meeting day<select data-set="weekday">' + days.map(function (d, i) {
					return '<option value="' + i + '"' + (+s.weekday === i ? ' selected' : '') + '>' + d + '</option>';
				}).join('') + '</select></label>' +
				'<label>Starts<input type="time" data-set="start" value="' + esc(s.start) + '"></label>' +
				'<label>Minutes<input type="number" min="15" max="240" data-set="minutes" value="' + esc(s.minutes) + '"></label>' +
				'<label>Show the next term this many weeks before it starts<input type="number" min="1" max="26" data-set="weeks" value="' + esc(s.weeks) + '"></label></div>' +
				'<fieldset class="tp-fs"><legend>Who gets planner links</legend><p class="tp-muted">Holders of these positions and their sub-positions. With none ticked: positions with "Senior Patrol Leader" in the title.</p>';
			(D.positions || []).forEach(function (p) {
				var on = (s.link_positions || []).indexOf(p.id) > -1;
				h += '<label class="tp-check' + (p.sub ? ' tp-sub' : '') + '"><input type="checkbox" data-set-pos value="' + p.id + '"' + (on ? ' checked' : '') + '> ' + esc(p.title) + (D.linkDefault && D.linkIds.indexOf(p.id) > -1 ? ' <span class="tp-muted">(now)</span>' : '') + '</label>';
			});
			h += '</fieldset><div class="tp-panel-btns"><button type="button" class="tp-btn tp-btn-primary" data-act="set-save">Save settings</button><button type="button" class="tp-btn" data-act="close">Cancel</button><span class="tp-panel-msg" data-tp-msg></span></div>';
		}
		return h + '</div></div>';
	}

	function draw() {
		var focus = document.activeElement && root.contains(document.activeElement) ? document.activeElement.getAttribute('data-act') : null;
		root.innerHTML = drawWho() +
			'<div class="tp-wrap"><nav class="tp-list" aria-label="Troop meetings">' + drawList() + '</nav>' +
			'<main class="tp-main">' + drawPlan() + '</main>' +
			(edit ? '<aside class="tp-libs" aria-label="Modules">' + drawLibrary() + '</aside>' : '') + '</div>' +
			drawPrint() + drawPanel();
		paintNote();
		if (focus === 'pick') {
			var b = root.querySelector('.tp-meet.is-on');
			if (b) {
				b.focus();
			}
		}
	}

	function msg(text) {
		var el = root.querySelector('[data-tp-msg]');
		if (el) {
			el.textContent = text;
		}
	}

	/* ----- Changes ----- */

	function newItem(md) {
		return { module: md.id, name: md.name, color: md.color, minutes: md.minutes, details: md.details, run: md.run, runLabel: md.runLabel };
	}
	function addAt(id, at) {
		var md = mod(id);
		if (!md) {
			return;
		}
		var items = cur().items;
		items.splice(at == null ? items.length : at, 0, newItem(md));
		changed();
		draw();
	}
	function move(from, to) {
		var items = cur().items;
		if (to < 0 || to >= items.length || from === to) {
			return;
		}
		items.splice(to, 0, items.splice(from, 1)[0]);
		changed();
		draw();
	}

	root.addEventListener('click', function (e) {
		var el = e.target.closest('[data-act]');
		if (!el || !root.contains(el)) {
			return;
		}
		var act = el.getAttribute('data-act');
		var i = parseInt(el.getAttribute('data-i'), 10);
		var m = cur();
		switch (act) {
			case 'pick':
				sel = i;
				note = '';
				draw();
				break;
			case 'earlier':
				showPast = !(showPast || (m && m.past));
				if (!showPast && m && m.past) {
					sel = pickStart();
				}
				draw();
				break;
			case 'ready':
				m.status = m.status === 'ready' ? 'draft' : 'ready';
				changed();
				draw();
				break;
			case 'print':
				window.print();
				break;
			case 'minus':
				// To the 5 below (7 -> 5, 10 -> 5), never under 5 (or under what it was).
				var mins = m.items[i].minutes;
				m.items[i].minutes = Math.max(Math.min(5, mins), mins % 5 ? mins - mins % 5 : mins - 5);
				changed();
				draw();
				break;
			case 'plus':
				m.items[i].minutes = Math.min(180, m.items[i].minutes + 5 - (m.items[i].minutes % 5));
				changed();
				draw();
				break;
			case 'up':
				move(i, i - 1);
				break;
			case 'down':
				move(i, i + 1);
				break;
			case 'remove':
				m.items.splice(i, 1);
				changed();
				draw();
				break;
			case 'add':
				addAt(parseInt(el.getAttribute('data-mod'), 10));
				break;
			case 'copy':
				var prev = previous();
				if (prev) {
					m.items = prev.items.map(function (it) {
						return Object.assign({}, it);
					});
					changed();
					draw();
				}
				break;
			case 'panel':
				panel = el.getAttribute('data-p');
				draft = modules.filter(function (x) {
					return x.active;
				}).map(function (x) {
					return Object.assign({}, x);
				});
				draw();
				var first = root.querySelector('.tp-panel input, .tp-panel button');
				if (first) {
					first.focus();
				}
				break;
			case 'close-bg':
				if (e.target !== el) {
					return;
				}
			// falls through
			case 'close':
				panel = '';
				draw();
				break;
			case 'ed-up':
			case 'ed-down':
				var to = act === 'ed-up' ? i - 1 : i + 1;
				draft.splice(to, 0, draft.splice(i, 1)[0]);
				draw();
				break;
			case 'ed-del':
				draft.splice(i, 1);
				draw();
				break;
			case 'ed-add':
				draft.push({ id: 0, name: '', color: '#996633', minutes: 10, details: '', run: '', runLabel: '', active: true });
				draw();
				var names = root.querySelectorAll('[data-ed="name"]');
				if (names.length) {
					names[names.length - 1].focus();
				}
				break;
			case 'ed-save':
				msg('Saving…');
				post('trp_planner_modules', { modules: JSON.stringify(draft) }).then(function (r) {
					if (!r || !r.success) {
						msg((r && r.data && r.data.message) || 'Not saved.');
						return;
					}
					var fresh = r.data.modules;
					var ids = fresh.map(function (x) {
						return x.id;
					});
					modules = fresh.concat(modules.filter(function (x) {
						return ids.indexOf(x.id) < 0;
					}).map(function (x) {
						return Object.assign(x, { active: false });
					}));
					panel = '';
					draw();
				});
				break;
			case 'link-send':
			case 'link-off':
				if (act === 'link-off' && !window.confirm('Turn off this planner link? It will stop working right away.')) {
					return;
				}
				msg(act === 'link-off' ? 'Turning off…' : 'Sending…');
				post('trp_planner_link', { roster_id: el.getAttribute('data-r'), what: act === 'link-off' ? 'revoke' : 'send' }).then(function (r) {
					if (r && r.success) {
						D.people = r.data.people;
						draw();
						msg(r.data.message || 'Link turned off.');
					} else {
						msg((r && r.data && r.data.message) || 'Something went wrong.');
					}
				});
				break;
			case 'set-save':
				var s = {};
				root.querySelectorAll('[data-set]').forEach(function (f) {
					s[f.getAttribute('data-set')] = f.value;
				});
				s.link_positions = [];
				root.querySelectorAll('[data-set-pos]:checked').forEach(function (f) {
					s.link_positions.push(parseInt(f.value, 10));
				});
				msg('Saving…');
				saveAll();
				post('trp_planner_settings', { settings: JSON.stringify(s) }).then(function (r) {
					if (r && r.success) {
						window.location.reload();
					} else {
						msg((r && r.data && r.data.message) || 'Not saved.');
					}
				});
				break;
		}
	});

	root.addEventListener('input', function (e) {
		var el = e.target;
		var act = el.getAttribute('data-act');
		var ed = el.getAttribute('data-ed');
		var i = parseInt(el.getAttribute('data-i'), 10);
		if (act === 'theme') {
			cur().theme = el.value;
			changed();
		} else if (act === 'details') {
			cur().items[i].details = el.value;
			changed();
		} else if (ed && draft && draft[i]) {
			draft[i][ed] = ed === 'minutes' ? Math.max(1, Math.min(180, parseInt(el.value, 10) || 1)) : el.value;
		}
	});

	root.addEventListener('change', function (e) {
		var el = e.target;
		var act = el.getAttribute('data-act');
		var ed = el.getAttribute('data-ed');
		var i = parseInt(el.getAttribute('data-i'), 10);
		if (act === 'run') {
			var it = cur().items[i];
			it.run = el.value;
			it.runLabel = runLabel(el.value).replace(/^\s+/, '');
			changed();
		} else if (act === 'theme') {
			// Update the meeting list without moving focus.
			var list = root.querySelector('.tp-list');
			if (list) {
				list.innerHTML = drawList();
			}
		} else if (ed === 'run' && draft && draft[i]) {
			draft[i].run = el.value;
		}
	});

	root.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && panel) {
			panel = '';
			draw();
		}
	});

	/* ----- Drag and drop ----- */

	root.addEventListener('pointerdown', function (e) {
		var grip = e.target.closest('[data-grip]');
		if (grip) {
			var row = grip.closest('.tp-row');
			row.setAttribute('draggable', 'true');
		}
	});
	root.addEventListener('dragstart', function (e) {
		var lib = e.target.closest && e.target.closest('[data-mod]');
		var row = e.target.closest && e.target.closest('.tp-row[draggable="true"]');
		if (lib) {
			drag = { mod: parseInt(lib.getAttribute('data-mod'), 10) };
			e.dataTransfer.effectAllowed = 'copy';
		} else if (row) {
			drag = { row: parseInt(row.getAttribute('data-row'), 10) };
			e.dataTransfer.effectAllowed = 'move';
			row.classList.add('is-drag');
		} else {
			return;
		}
		e.dataTransfer.setData('text/plain', 'tp');
	});
	root.addEventListener('dragend', function () {
		drag = null;
		root.querySelectorAll('.tp-row[draggable]').forEach(function (r) {
			r.removeAttribute('draggable');
			r.classList.remove('is-drag', 'is-over');
		});
		root.querySelectorAll('.is-over').forEach(function (x) {
			x.classList.remove('is-over');
		});
	});
	function target(e) {
		return e.target.closest && (e.target.closest('.tp-row') || e.target.closest('[data-drop]'));
	}
	root.addEventListener('dragover', function (e) {
		var t = drag && target(e);
		if (!t) {
			return;
		}
		e.preventDefault();
		root.querySelectorAll('.is-over').forEach(function (x) {
			if (x !== t) {
				x.classList.remove('is-over');
			}
		});
		t.classList.add('is-over');
	});
	root.addEventListener('drop', function (e) {
		var t = drag && target(e);
		if (!t) {
			return;
		}
		e.preventDefault();
		var d = drag;
		drag = null;
		var at = t.hasAttribute('data-drop') ? cur().items.length : parseInt(t.getAttribute('data-row'), 10);
		if (d.mod) {
			addAt(d.mod, at);
		} else if (d.row !== undefined) {
			move(d.row, d.row < at ? at - 1 : at);
		}
	});

	draw();
}());
