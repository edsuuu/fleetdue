const root = document.documentElement;

const apply = () => {
    const appearance = localStorage.getItem('appearance');

    if (appearance === 'light' || appearance === 'dark') {
        root.dataset.theme = appearance;

        return;
    }

    delete root.dataset.theme;
};

window.appearance = {
    get current() {
        return localStorage.getItem('appearance') ?? 'system';
    },
    set(appearance) {
        localStorage.setItem('appearance', appearance);
        apply();
    },
};

// O wire:navigate troca os atributos do <html> pelos da página nova, que vem sem o tema escolhido.
document.addEventListener('livewire:navigated', apply);

const warn = () => window.dispatchEvent(new CustomEvent('toast', {
    detail: { variant: 'danger', text: 'Não deu para falar com o servidor. Confira a rede e tente de novo.' },
}));

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure }) => {
        onFailure(warn);

        onError(({ response, preventDefault }) => {
            if (response.status >= 500) {
                preventDefault();
                warn();
            }
        });
    });
});

// Régua da hora: só marca, na tela, o que vence entre agora e a hora escolhida. O estado gravado não muda.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('ruler', ({ now, days, where }) => ({
        at: now,
        leaving: 0,
        returning: 0,
        init() {
            this.$watch('at', () => this.mark());
            // Trocar de página redesenha as barras sem a marca.
            this.stopListening = window.Livewire.hook('morphed', () => this.mark());
        },
        destroy() {
            this.stopListening();
        },
        get label() {
            return `${days[Math.floor(this.at / 24)]} ${String(this.at % 24).padStart(2, '0')}:00`;
        },
        get summary() {
            if (this.at === now) {
                return 'agora';
            }

            if (this.at < now) {
                return 'já passou';
            }

            const parts = [
                this.leaving > 0 ? `${this.leaving} ${this.leaving === 1 ? 'sai' : 'saem'}` : '',
                this.returning > 0 ? `${this.returning} ${this.returning === 1 ? 'volta' : 'voltam'}` : '',
            ].filter(Boolean);

            return `${parts.join(', ') || 'nada sai nem volta'}${where}`;
        },
        move(hours) {
            this.at = Math.min(Math.max(this.at + hours, 0), days.length * 24 - 1);
        },
        mark() {
            const due = [...this.$root.querySelectorAll('[data-due]')].filter((bar) => {
                const reached = Number(bar.dataset.due) > now && Number(bar.dataset.due) <= this.at;
                bar.classList.toggle('is-due', reached);

                return reached;
            });

            this.leaving = due.filter((bar) => bar.dataset.state === 'reserved').length;
            this.returning = due.length - this.leaving;
            this.follow();
        },
        // No celular os dias rolam por dentro: a linha não pode sair da parte à vista.
        follow() {
            const { region } = this.$refs;
            const track = region.querySelector('.timeline-track').clientWidth;
            const room = region.clientWidth - (region.scrollWidth - track);
            const line = (this.at / (days.length * 24)) * track;

            if (line < region.scrollLeft || line > region.scrollLeft + room) {
                region.scrollLeft = line - room / 2;
            }
        },
    }));
});
