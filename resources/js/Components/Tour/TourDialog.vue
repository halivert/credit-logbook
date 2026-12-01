<script setup lang="ts">
import { ref, useId } from "vue"
import Modal from "@/Components/Modal.vue"
import CloseIcon from "@/Components/Icons/CloseIcon.vue"

/**
 * A "¿Cómo funciona?" button that opens a page's tour.
 */

defineProps<{
    title: string
    /** Bigger, for an empty page where it's the way to start */
    prominent?: boolean
}>()

const open = ref(false)
const id = useId()
</script>

<template>
    <button
        type="button"
        :class="prominent ? 'btn is-primary' : 'link text-small'"
        @click="open = true"
    >
        ¿Cómo funciona?
    </button>

    <Modal :show="open" max-width="4xl" :labelledby="id" @close="open = false">
        <div class="p-4 sm:p-6 space-y-4">
            <header class="flex items-center justify-between gap-3">
                <h2 :id="id" class="text-large">{{ title }}</h2>
                <button type="button" class="btn is-icon" @click="open = false">
                    <CloseIcon class="size-4" />
                    <span class="sr-only">Cerrar</span>
                </button>
            </header>

            <slot />
        </div>
    </Modal>
</template>
