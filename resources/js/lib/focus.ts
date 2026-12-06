import { nextTick } from 'vue';

/** Scrolls the row with this code into view once rendered; rows loaded after mount call it when they arrive. */
export async function scrollToCode(code: string | null | undefined): Promise<void> {
    if (!code) {
        return;
    }
    await nextTick();
    document.getElementById(code)?.scrollIntoView({ block: 'center' });
}
