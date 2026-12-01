import {ref} from 'vue';

export const handoffActive = ref(false);

export function setHandoffActive(active: boolean): void {
    handoffActive.value = active;
}
