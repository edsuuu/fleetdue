<div
    x-data="{
        toasts: [],
        lastId: 0,
        push(detail) {
            const toast = { id: ++this.lastId, text: detail.text, variant: detail.variant ?? 'success' };

            this.toasts.push(toast);

            {{-- Erro fica até a pessoa fechar; sucesso some sozinho. --}}
            if (toast.variant !== 'danger') {
                setTimeout(() => this.close(toast.id), 5000);
            }
        },
        close(id) {
            this.toasts = this.toasts.filter((item) => item.id !== id);
        },
    }"
    x-on:toast.window="push($event.detail)"
    class="toasts"
    aria-live="polite"
>
    <template x-for="toast in toasts" :key="toast.id">
        <p class="notice toast" :class="toast.variant === 'danger' ? 'notice-danger' : 'notice-success'">
            <span x-text="toast.text"></span>
            <button type="button" x-show="toast.variant === 'danger'" x-on:click="close(toast.id)" class="link">Fechar</button>
        </p>
    </template>
</div>
