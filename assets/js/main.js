/* Base Online — interações */
(function () {
  'use strict';

  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  /* ---------- Menu no telemóvel ---------- */
  var toggle = document.querySelector('.menu-toggle');
  var nav = document.getElementById('menu');
  if (toggle && nav) {
    var setMenu = function (open) {
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', open ? 'Fechar menu' : 'Abrir menu');
      nav.classList.toggle('is-open', open);
    };
    toggle.addEventListener('click', function () {
      setMenu(toggle.getAttribute('aria-expanded') !== 'true');
    });
    nav.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () { setMenu(false); });
    });
  }

  /* ---------- Painel de serviços no menu ---------- */
  var svcWrap = document.querySelector('.nav__services');
  if (svcWrap) {
    var trigger = svcWrap.querySelector('.nav__trigger');
    var mega = document.getElementById('mega');
    var closeTimer = null;
    var isDesktop = function () { return !window.matchMedia('(max-width: 820px)').matches; };
    var setMega = function (open) {
      trigger.setAttribute('aria-expanded', String(open));
      mega.classList.toggle('is-open', open);
    };
    trigger.addEventListener('click', function () {
      setMega(trigger.getAttribute('aria-expanded') !== 'true');
    });
    svcWrap.addEventListener('mouseenter', function () {
      if (!isDesktop()) return;
      clearTimeout(closeTimer); setMega(true);
    });
    svcWrap.addEventListener('mouseleave', function () {
      if (!isDesktop()) return;
      closeTimer = setTimeout(function () { setMega(false); }, 180);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && mega.classList.contains('is-open')) { setMega(false); trigger.focus(); }
    });
    document.addEventListener('click', function (e) {
      if (isDesktop() && !svcWrap.contains(e.target)) setMega(false);
    });
    svcWrap.addEventListener('focusout', function (e) {
      if (isDesktop() && !svcWrap.contains(e.relatedTarget)) setMega(false);
    });
  }

  /* ---------- Índice de serviços: abre um de cada vez ---------- */
  var services = document.querySelectorAll('.service');
  var mobileMQ = window.matchMedia('(max-width: 820px)');
  services.forEach(function (service) {
    var head = service.querySelector('.service__head');
    head.addEventListener('click', function () {
      if (mobileMQ.matches) return; /* no telemóvel os cartões estão sempre abertos */
      var wasOpen = service.classList.contains('is-open');
      services.forEach(function (s) {
        s.classList.remove('is-open');
        s.querySelector('.service__head').setAttribute('aria-expanded', 'false');
      });
      if (!wasOpen) {
        service.classList.add('is-open');
        head.setAttribute('aria-expanded', 'true');
      }
      hidePreview();
    });
  });

  /* ---------- Telemóvel: navegação dos cartões de serviços ---------- */
  var track = document.getElementById('services-track');
  if (track) {
    var navEl = document.createElement('div');
    navEl.className = 'services__nav';
    navEl.innerHTML = '<span>Arrasta para o lado →</span><div class="services__dots"></div>';
    track.parentNode.insertBefore(navEl, track.nextSibling);
    var dotsWrap = navEl.querySelector('.services__dots');
    var dots = [];
    services.forEach(function (s, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.setAttribute('aria-label', 'Serviço ' + (i + 1));
      b.addEventListener('click', function () {
        track.scrollTo({ left: s.offsetLeft - track.offsetLeft - 20, behavior: reduceMotion ? 'auto' : 'smooth' });
      });
      dotsWrap.appendChild(b); dots.push(b);
    });
    var setActive = function () {
      var x = track.scrollLeft, best = 0, bestD = Infinity;
      services.forEach(function (s, i) {
        var d = Math.abs(s.offsetLeft - track.offsetLeft - 20 - x);
        if (d < bestD) { bestD = d; best = i; }
      });
      if (track.scrollLeft + track.clientWidth >= track.scrollWidth - 4) best = services.length - 1;
      dots.forEach(function (d, i) { d.classList.toggle('is-active', i === best); });
    };
    track.addEventListener('scroll', function () { window.requestAnimationFrame(setActive); }, { passive: true });
    setActive();
  }

  /* ---------- Linha do tempo que se preenche com o scroll ---------- */
  var timeline = document.querySelector('.timeline');
  if (timeline) {
    var tTrack = timeline.querySelector('.timeline__track');
    var tFill = timeline.querySelector('.timeline__fill');
    var tSteps = timeline.querySelectorAll('.promise');
    var tTicking = false;
    var layoutTrack = function () {
      var first = tSteps[0].querySelector('.promise__n');
      var last = tSteps[tSteps.length - 1].querySelector('.promise__n');
      var base = timeline.getBoundingClientRect().top;
      var a = first.getBoundingClientRect(), b = last.getBoundingClientRect();
      tTrack.style.top = (a.top - base + a.height / 2) + 'px';
      tTrack.style.bottom = 'auto';
      tTrack.style.height = (b.top - a.top) + 'px';
      tTrack.style.left = (a.left - timeline.getBoundingClientRect().left + a.width / 2 - 1) + 'px';
    };
    var updateTimeline = function () {
      tTicking = false;
      var point = window.innerHeight * 0.62;
      var r = tTrack.getBoundingClientRect();
      var h = reduceMotion ? r.height : Math.max(0, Math.min(r.height, point - r.top));
      tFill.style.height = h + 'px';
      tSteps.forEach(function (step) {
        var n = step.querySelector('.promise__n').getBoundingClientRect();
        step.classList.toggle('is-active', reduceMotion || n.top + n.height / 2 <= point);
      });
    };
    layoutTrack(); updateTimeline();
    window.addEventListener('resize', function () { layoutTrack(); updateTimeline(); });
    window.addEventListener('load', function () { layoutTrack(); updateTimeline(); });
    window.addEventListener('scroll', function () {
      if (!tTicking) { tTicking = true; window.requestAnimationFrame(updateTimeline); }
    }, { passive: true });
  }

  /* ---------- Formulário de contacto ---------- */
  var form = document.getElementById('form-contacto');
  if (form) {
    var status = form.querySelector('.form__status');
    var submit = form.querySelector('.form__submit');
    var tField = document.getElementById('f-t');
    if (tField) tField.value = String(Date.now());

    var showStatus = function (msg, isError) {
      status.hidden = false;
      status.textContent = msg;
      status.classList.toggle('is-error', !!isError);
      status.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
    };

    /* Serviço escolhido a partir da página de onde a pessoa veio (?servico=...) */
    var params = new URLSearchParams(window.location.search);
    var pre = params.get('servico');
    if (pre) {
      form.querySelectorAll('input[name="servicos[]"]').forEach(function (cb) {
        if (cb.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, '-') === pre) cb.checked = true;
      });
    }
    if (params.get('enviado')) showStatus('Obrigado! Recebi a tua mensagem e respondo em breve.', false);
    if (params.get('erro')) showStatus('Não foi possível enviar. Confirma os campos ou fala comigo pelo WhatsApp.', true);

    var validate = function () {
      var ok = true;
      form.querySelectorAll('[required]').forEach(function (el) {
        var field = el.closest('.field');
        var valid = el.type === 'checkbox' ? el.checked : el.value.trim() !== '' && el.checkValidity();
        if (field) field.classList.toggle('has-error', !valid);
        if (!valid && ok) { el.focus(); ok = false; }
      });
      return ok;
    };
    form.querySelectorAll('[required]').forEach(function (el) {
      el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', function () {
        var field = el.closest('.field');
        if (field && field.classList.contains('has-error')) validate();
      });
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!validate()) return;
      if (window.location.protocol === 'file:') {
        showStatus('Pré-visualização: o envio só funciona com o site no alojamento.', false);
        return;
      }
      submit.disabled = true;
      var label = submit.textContent;
      submit.textContent = 'A enviar…';
      fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          showStatus(data.mensagem, !data.ok);
          if (data.ok) { form.reset(); if (tField) tField.value = String(Date.now()); }
        })
        .catch(function () { showStatus('Não foi possível enviar agora. Tenta de novo ou fala comigo pelo WhatsApp.', true); })
        .then(function () { submit.disabled = false; submit.textContent = label; });
    });
  }

  /* ---------- Entradas ao fazer scroll ---------- */
  var items = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window && !reduceMotion) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    items.forEach(function (el) { io.observe(el); });
  } else {
    items.forEach(function (el) { el.classList.add('is-visible'); });
  }

  /* ---------- Texto gigante que mexe com o scroll ---------- */
  var bigLines = document.querySelectorAll('.bigtext__line');
  var bigWrap = document.querySelector('.bigtext');
  var ticking = false;
  function updateBigText() {
    ticking = false;
    if (!bigWrap) return;
    var rect = bigWrap.getBoundingClientRect();
    var progress = (window.innerHeight - rect.top) / (window.innerHeight + rect.height); // 0 → 1
    progress = Math.max(0, Math.min(1, progress));
    bigLines.forEach(function (line) {
      var speed = parseFloat(line.getAttribute('data-speed')) || 0;
      var base = speed > 0 ? -30 : 0;                  // ponto de partida em %
      var x = base + progress * speed * 80;            // deslocação total
      line.style.transform = 'translateX(' + x + '%)';
    });
  }
  if (bigLines.length && !reduceMotion) {
    window.addEventListener('scroll', function () {
      if (!ticking) { requestAnimationFrame(updateBigText); ticking = true; }
    }, { passive: true });
    updateBigText();
  }

  /* ---------- A partir daqui: só em computador com rato ---------- */
  if (!finePointer || reduceMotion) return;

  /* Cursor personalizado */
  var cursor = document.querySelector('.cursor');
  var dot = document.querySelector('.cursor__dot');
  var ring = document.querySelector('.cursor__ring');
  var mx = window.innerWidth / 2, my = window.innerHeight / 2;
  var rx = mx, ry = my;

  /* Pré-visualização dos serviços */
  var preview = document.querySelector('.preview');
  var previewInner = document.querySelector('.preview__inner');
  var px = mx, py = my, previewOn = false;

  window.addEventListener('mousemove', function (e) {
    mx = e.clientX; my = e.clientY;
    dot.style.transform = 'translate(' + mx + 'px,' + my + 'px)';
    cursor.classList.remove('is-hidden');
  });
  document.addEventListener('mouseleave', function () { cursor.classList.add('is-hidden'); });

  document.querySelectorAll('a, button').forEach(function (el) {
    el.addEventListener('mouseenter', function () { cursor.classList.add('is-link'); });
    el.addEventListener('mouseleave', function () { cursor.classList.remove('is-link'); });
  });

  function hidePreview() {
    if (!preview) return;
    previewOn = false;
    preview.classList.remove('is-visible');
  }

  services.forEach(function (service) {
    var head = service.querySelector('.service__head');
    var art = service.querySelector('.service__art');
    head.addEventListener('mouseenter', function () {
      if (service.classList.contains('is-open') || !art) return;
      previewInner.innerHTML = art.innerHTML;
      previewOn = true;
      preview.classList.add('is-visible');
    });
    head.addEventListener('mouseleave', hidePreview);
  });

  function loop() {
    rx += (mx - rx) * 0.18;
    ry += (my - ry) * 0.18;
    ring.style.transform = 'translate(' + rx + 'px,' + ry + 'px)';
    if (previewOn) {
      var tx = Math.max(mx + 60, window.innerWidth * 0.52);
      px += (tx - px) * 0.12;
      py += (my - 120 - py) * 0.12;
      preview.style.left = px + 'px';
      preview.style.top = py + 'px';
    } else {
      px = Math.max(mx + 60, window.innerWidth * 0.52); py = my - 120;
    }
    requestAnimationFrame(loop);
  }
  requestAnimationFrame(loop);

  /* Botões magnéticos */
  document.querySelectorAll('.magnetic').forEach(function (btn) {
    btn.addEventListener('mousemove', function (e) {
      var r = btn.getBoundingClientRect();
      var x = (e.clientX - r.left - r.width / 2) * 0.25;
      var y = (e.clientY - r.top - r.height / 2) * 0.35;
      btn.style.transform = 'translate(' + x + 'px,' + y + 'px)';
    });
    btn.addEventListener('mouseleave', function () { btn.style.transform = ''; });
  });

  /* Brilho do hero que segue o rato */
  var shell = document.querySelector('.hero-shell');
  if (shell) {
    shell.addEventListener('mousemove', function (e) {
      var r = shell.getBoundingClientRect();
      shell.style.setProperty('--sx', (e.clientX - r.left) + 'px');
      shell.style.setProperty('--sy', (e.clientY - r.top) + 'px');
      shell.classList.add('has-spot');
    });
    shell.addEventListener('mouseleave', function () { shell.classList.remove('has-spot'); });
  }

})();

/* Ano no rodapé */
(function () {
  var ano = document.getElementById('ano');
  if (ano) ano.textContent = new Date().getFullYear();
})();

/* Vídeos das capas: tocam sempre que estão visíveis no ecrã */
(function () {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var videos = document.querySelectorAll('.work__video');
  if (!videos.length) return;
  var play = function (v) { var p = v.play(); if (p && p.catch) p.catch(function () {}); };
  if (!('IntersectionObserver' in window)) { videos.forEach(play); return; }
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { if (e.isIntersecting) play(e.target); else e.target.pause(); });
  }, { threshold: 0.25 });
  videos.forEach(function (v) { io.observe(v); });
})();
