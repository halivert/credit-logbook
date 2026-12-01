<script setup lang="ts">
import type { Pocket } from "./types"
import { router, useForm } from "@inertiajs/vue3"
import { nextTick, ref } from "vue"
import { useFormat } from "@/format"
import InputError from "@/Components/InputError.vue"
import TextInput from "@/Components/TextInput.vue"
import PencilIcon from "@/Components/Icons/PencilIcon.vue"
import TrashIcon from "@/Components/Icons/TrashIcon.vue"

const props = defineProps<{
    pocket: Pocket
    /** Only shown, as in a tour */
    readonly?: boolean
}>()

const { toCurrency } = useFormat()

const editing = ref(false)
const input = ref<InstanceType<typeof TextInput> | null>(null)

const form = useForm({
    name: props.pocket.name,
    balance: String(props.pocket.balance),
})

async function edit() {
    form.name = props.pocket.name
    form.balance = String(Number(props.pocket.balance))
    form.clearErrors()
    editing.value = true
    await nextTick()
    input.value?.focus()
}

function save() {
    form.put(route("pockets.update", props.pocket.id), {
        preserveScroll: true,
        onSuccess: () => (editing.value = false),
    })
}

function destroy() {
    if (confirm(`¿Borrar el apartado "${props.pocket.name}"?`)) {
        router.delete(route("pockets.destroy", props.pocket.id), {
            preserveScroll: true,
        })
    }
}
</script>

<template>
    <li class="py-3">
        <form v-if="editing" class="space-y-2" @submit.prevent="save">
            <div class="flex items-start gap-2">
                <TextInput
                    v-model="form.name"
                    class="min-w-0 flex-1"
                    maxlength="255"
                    required
                    aria-label="Nombre del apartado"
                />
                <TextInput
                    ref="input"
                    v-model="form.balance"
                    type="number"
                    inputmode="decimal"
                    step="0.01"
                    min="0"
                    class="w-32"
                    required
                    :aria-label="`Cuánto tiene ${pocket.name}`"
                />
            </div>
            <InputError :message="form.errors.name ?? form.errors.balance" />
            <div class="flex gap-2">
                <button type="submit" class="btn is-primary" :disabled="form.processing">
                    Guardar
                </button>
                <button type="button" class="btn" @click="editing = false">
                    Cancelar
                </button>
            </div>
        </form>

        <div v-else class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium">{{ pocket.name }}</p>
                <p class="text-small text-muted">
                    Paga el {{ Math.round(pocket.share * 100) }}%
                </p>
            </div>
            <p class="font-semibold">{{ toCurrency(pocket.balance) }}</p>
            <div v-if="!readonly" class="actions is-compact flex-nowrap shrink-0">
                <button type="button" class="btn is-icon" @click="edit">
                    <PencilIcon class="size-4" />
                    <span class="sr-only">Actualizar {{ pocket.name }}</span>
                </button>
                <button type="button" class="btn is-error is-icon" @click="destroy">
                    <TrashIcon class="size-4" />
                    <span class="sr-only">Borrar {{ pocket.name }}</span>
                </button>
            </div>
        </div>
    </li>
</template>
