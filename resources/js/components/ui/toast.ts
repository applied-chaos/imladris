import { reactive } from 'vue';

export interface ToastMessage {
    id: number;
    text: string;
    tone: 'ok' | 'bad' | 'info';
}

let next = 1;
export const toasts = reactive<ToastMessage[]>([]);

export function dismiss(id: number): void {
    const index = toasts.findIndex((toast) => toast.id === id);
    if (index >= 0) {
        toasts.splice(index, 1);
    }
}

/** Shows a toast for five seconds; `ToastHost` (in AppLayout) renders it. */
export function toast(text: string, tone: ToastMessage['tone'] = 'ok'): void {
    const id = next++;
    toasts.push({ id, text, tone });
    setTimeout(() => dismiss(id), 5000);
}
