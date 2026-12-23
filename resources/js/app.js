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
