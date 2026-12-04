import { onBeforeUnmount, type Ref, watch } from 'vue';

/** Closes a popup on an outside press or Escape, and hands focus back to its trigger. Listeners exist only while open. */
export function useDismiss(
    root: Ref<HTMLElement | null>,
    open: Ref<boolean>,
    trigger?: () => HTMLElement | null | undefined,
): void {
    function away(event: MouseEvent): void {
        if (
            root.value !== null &&
            event.target instanceof Node &&
            !root.value.contains(event.target)
        ) {
            open.value = false;
        }
    }
    function onEscape(event: KeyboardEvent): void {
        if (event.key === 'Escape') {
            event.stopPropagation();
            open.value = false;
            trigger?.()?.focus();
        }
    }
    function detach(): void {
        document.removeEventListener('mousedown', away);
        document.removeEventListener('keydown', onEscape);
    }
    watch(open, (isOpen) => {
        detach();
        if (isOpen) {
            document.addEventListener('mousedown', away);
            document.addEventListener('keydown', onEscape);
        }
    });
    onBeforeUnmount(detach);
}
