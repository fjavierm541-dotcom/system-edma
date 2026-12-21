document.addEventListener('DOMContentLoaded', () => {
    const shell = document.getElementById('campusShell');
    const sidebar = document.getElementById('campusSidebar');
    const toggle = document.getElementById('campusSidebarToggle');
    const overlay = document.getElementById('campusSidebarOverlay');

    if (!shell || !sidebar || !toggle || !overlay) {
        return;
    }

    const mobileQuery = window.matchMedia('(max-width: 767.98px)');
    const storageKey = 'edmaCampusSidebarCollapsed';

    const closeMobile = () => {
        sidebar.classList.remove('show');
        overlay.classList.remove('show');
        overlay.setAttribute('aria-hidden', 'true');
        overlay.setAttribute('tabindex', '-1');
        toggle.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
    };

    const openMobile = () => {
        sidebar.classList.add('show');
        overlay.classList.add('show');
        overlay.setAttribute('aria-hidden', 'false');
        overlay.removeAttribute('tabindex');
        toggle.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
    };

    const restoreDesktop = () => {
        const collapsed = localStorage.getItem(storageKey) === 'true';
        shell.classList.toggle('sidebar-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', String(!collapsed));
    };

    toggle.addEventListener('click', () => {
        if (mobileQuery.matches) {
            sidebar.classList.contains('show') ? closeMobile() : openMobile();
            return;
        }

        shell.classList.toggle('sidebar-collapsed');
        const collapsed = shell.classList.contains('sidebar-collapsed');
        localStorage.setItem(storageKey, String(collapsed));
        toggle.setAttribute('aria-expanded', String(!collapsed));
    });

    overlay.addEventListener('click', closeMobile);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.classList.contains('show')) {
            closeMobile();
            toggle.focus();
        }
    });

    mobileQuery.addEventListener('change', () => {
        closeMobile();
        if (!mobileQuery.matches) {
            restoreDesktop();
        }
    });

    if (mobileQuery.matches) {
        closeMobile();
    } else {
        restoreDesktop();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-exam-root]');

    if (!root) {
        return;
    }

    const questions = [...root.querySelectorAll('[data-exam-question]')];
    const total = Number(root.dataset.total || questions.length);
    const navigation = root.dataset.navigation;
    const progress = root.querySelector('[data-exam-progress]');
    const progressContainer = progress?.closest('[role="progressbar"]');
    const answeredLabel = root.querySelector('[data-answered-count]');
    const pendingLabel = root.querySelector('[data-pending-count]');
    const modalAnswered = root.querySelector('[data-modal-answered]');
    const currentLabel = root.querySelector('[data-current-number]');
    const previousButton = root.querySelector('[data-question-previous]');
    const nextButton = root.querySelector('[data-question-next]');
    const jumpButtons = [...root.querySelectorAll('[data-question-jump]')];
    const finalizeForm = root.querySelector('[data-finalize-form]');
    let current = 0;
    let answered = Number(root.dataset.answered || 0);
    let expiring = false;

    const updateProgress = () => {
        const percent = total > 0 ? (answered / total) * 100 : 0;
        if (progress) progress.style.width = `${percent}%`;
        progressContainer?.setAttribute('aria-valuenow', String(answered));
        if (answeredLabel) answeredLabel.textContent = String(answered);
        if (pendingLabel) pendingLabel.textContent = String(Math.max(0, total - answered));
        if (modalAnswered) modalAnswered.textContent = String(answered);
    };

    const setSaveStatus = (form, state, message) => {
        const status = form.querySelector('[data-save-status]');
        const icon = status?.querySelector('i');
        const text = status?.querySelector('span');
        if (!status || !icon || !text) return;
        status.classList.remove('is-saving', 'is-saved', 'is-error', 'is-unsaved');
        status.classList.add(`is-${state}`);
        icon.className = `bi ${state === 'saving' ? 'bi-arrow-repeat' : state === 'saved' ? 'bi-cloud-check-fill' : state === 'error' ? 'bi-cloud-slash' : 'bi-cloud'} `;
        text.textContent = message;
    };

    const saveAnswer = async (form) => {
        if (form.dataset.saving === 'true') return false;
        form.dataset.saving = 'true';
        setSaveStatus(form, 'saving', 'Guardando…');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                const errors = payload.errors ? Object.values(payload.errors).flat() : [];
                throw new Error(errors[0] || payload.message || 'No fue posible guardar la respuesta.');
            }

            const revision = form.querySelector('[data-answer-revision]');
            if (revision) revision.value = payload.revision_respuesta;
            form.dataset.dirty = 'false';

            const question = form.closest('[data-exam-question]');
            const wasAnswered = question.dataset.responded === 'true';
            question.dataset.responded = payload.respondida ? 'true' : 'false';
            if (payload.respondida && !wasAnswered) answered += 1;
            if (!payload.respondida && wasAnswered) answered = Math.max(0, answered - 1);

            const jump = root.querySelector(`[data-question-jump="${question.dataset.questionIndex}"]`);
            jump?.classList.toggle('is-answered', Boolean(payload.respondida));
            jump?.setAttribute('aria-label', `Pregunta ${question.dataset.questionOrder}, ${payload.respondida ? 'respondida' : 'pendiente'}`);
            updateProgress();
            setSaveStatus(form, 'saved', 'Respuesta guardada');
            return true;
        } catch (error) {
            setSaveStatus(form, 'error', error.message || 'Error al guardar');
            return false;
        } finally {
            form.dataset.saving = 'false';
        }
    };

    const showQuestion = (index) => {
        if (index < 0 || index >= questions.length) return;
        current = index;
        questions.forEach((question, position) => { question.hidden = position !== index; });
        jumpButtons.forEach((button, position) => {
            button.classList.toggle('is-current', position === index);
            button.setAttribute('aria-current', position === index ? 'step' : 'false');
        });
        if (currentLabel) currentLabel.textContent = questions[index]?.dataset.questionOrder || String(index + 1);
        if (previousButton) previousButton.disabled = index === 0;
        if (nextButton) nextButton.hidden = index === questions.length - 1;
        questions[index]?.querySelector('input:not([type="hidden"]), textarea')?.focus({ preventScroll: true });
    };

    questions.forEach((question) => {
        const form = question.querySelector('[data-answer-form]');
        let debounce;
        form?.addEventListener('input', () => {
            form.dataset.dirty = 'true';
            setSaveStatus(form, 'unsaved', 'Cambios sin guardar');
            if (navigation === 'libre') {
                window.clearTimeout(debounce);
                debounce = window.setTimeout(() => saveAnswer(form), 900);
            }
        });
        form?.addEventListener('change', () => {
            form.dataset.dirty = 'true';
            setSaveStatus(form, 'unsaved', 'Cambios sin guardar');
            if (navigation === 'libre') {
                window.clearTimeout(debounce);
                debounce = window.setTimeout(() => saveAnswer(form), 450);
            }
        });
        form?.addEventListener('submit', async (event) => {
            event.preventDefault();
            const saved = await saveAnswer(form);
            if (saved && navigation === 'secuencial' && Number(question.dataset.questionOrder) < total) {
                window.location.reload();
            }
        });
    });

    const move = async (direction) => {
        const form = questions[current]?.querySelector('[data-answer-form]');
        if (form?.dataset.dirty === 'true' && !await saveAnswer(form)) return;
        showQuestion(current + direction);
    };
    previousButton?.addEventListener('click', () => move(-1));
    nextButton?.addEventListener('click', () => move(1));
    jumpButtons.forEach((button) => button.addEventListener('click', async () => {
        const form = questions[current]?.querySelector('[data-answer-form]');
        if (form?.dataset.dirty === 'true' && !await saveAnswer(form)) return;
        showQuestion(Number(button.dataset.questionJump));
    }));

    root.querySelector('[data-finalize-trigger]')?.addEventListener('click', async () => {
        const form = questions[current]?.querySelector('[data-answer-form]');
        if (form?.dataset.dirty === 'true' && !await saveAnswer(form)) return;
        const modalElement = document.getElementById('confirmarEntrega');
        if (modalElement && window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
        }
    });

    const timer = root.querySelector('[data-evaluation-timer]');
    const timerValue = timer?.querySelector('strong');
    const warning = root.querySelector('[data-time-warning]');
    const expires = timer ? new Date(timer.dataset.expires).getTime() : null;
    let warningLevel = 0;

    const drawTimer = () => {
        if (!expires || expiring) return;
        const seconds = Math.max(0, Math.floor((expires - Date.now()) / 1000));
        const hours = Math.floor(seconds / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const remaining = seconds % 60;
        if (timerValue) timerValue.textContent = hours > 0
            ? `${hours}:${String(minutes).padStart(2, '0')}:${String(remaining).padStart(2, '0')}`
            : `${minutes}:${String(remaining).padStart(2, '0')}`;

        const level = seconds <= 60 ? 2 : seconds <= 300 ? 1 : 0;
        timer?.classList.toggle('is-warning', level === 1);
        timer?.classList.toggle('is-critical', level === 2);
        if (warning && level > warningLevel) {
            warning.hidden = false;
            warning.className = `campus-exam-warning ${level === 2 ? 'is-critical' : 'is-warning'}`;
            warning.innerHTML = `<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> ${level === 2 ? 'Queda un minuto. Guarda tu respuesta y finaliza.' : 'Quedan cinco minutos para finalizar.'}`;
            warningLevel = level;
        }

        if (seconds === 0) {
            expiring = true;
            if (warning) {
                warning.hidden = false;
                warning.className = 'campus-exam-warning is-critical';
                warning.textContent = 'El tiempo terminó. Estamos enviando tu intento.';
            }
            finalizeForm?.submit();
        }
    };

    updateProgress();
    showQuestion(0);
    drawTimer();
    window.setInterval(drawTimer, 1000);
});

document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-evaluation-question-form]');
    if (!form) return;

    const type = form.querySelector('[data-question-type]');
    const mode = form.querySelector('[data-grading-mode]');
    const options = form.querySelector('[data-question-options]');
    const shortAnswers = form.querySelector('[data-short-answers]');
    const caseSensitive = form.querySelector('[data-case-sensitive]');
    const rows = [...form.querySelectorAll('[data-option-row]')];

    const refresh = () => {
        const objective = ['seleccion_unica', 'seleccion_multiple', 'verdadero_falso'].includes(type.value);
        const short = type.value === 'respuesta_corta';
        options.hidden = !objective;
        shortAnswers.hidden = !short;
        caseSensitive.hidden = !short;
        mode.value = type.value === 'respuesta_abierta' ? 'manual' : 'automatica';
        mode.disabled = objective || type.value === 'respuesta_abierta';

        rows.forEach((row, index) => {
            const hidden = !objective || (type.value === 'verdadero_falso' && index > 1);
            row.hidden = hidden;
            row.querySelectorAll('input').forEach((input) => { input.disabled = hidden; });
        });
        if (type.value === 'verdadero_falso') {
            rows[0].querySelector('input[type="text"]').value ||= 'Verdadero';
            rows[1].querySelector('input[type="text"]').value ||= 'Falso';
        }
    };

    type.addEventListener('change', refresh);
    rows.forEach((row) => row.querySelector('input[type="checkbox"]')?.addEventListener('change', (event) => {
        if (event.target.checked && ['seleccion_unica', 'verdadero_falso'].includes(type.value)) {
            rows.forEach((other) => {
                const checkbox = other.querySelector('input[type="checkbox"]');
                if (checkbox !== event.target) checkbox.checked = false;
            });
        }
    }));
    form.addEventListener('submit', () => {
        mode.disabled = false;
        const box = document.getElementById('respuestasInputs');
        box.innerHTML = '';
        const accepted = type.value === 'respuesta_corta' ? document.getElementById('respuestasTexto').value : '';
        accepted.split(/\r?\n/).map((value) => value.trim()).filter(Boolean).forEach((value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'respuestas_aceptadas[]';
            input.value = value;
            box.appendChild(input);
        });
    });
    refresh();
});
