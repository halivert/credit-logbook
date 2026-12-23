<script setup lang="ts">
import { useForm } from "@inertiajs/vue3"
import { nextTick, ref } from "vue"
import InputError from "@/Components/InputError.vue"
import InputLabel from "@/Components/InputLabel.vue"
import TextInput from "@/Components/TextInput.vue"

defineProps<{
    /** Names already used, to suggest who pays */
    names: string[]
}>()

// The viewer's calendar day, "Y-m-d"
const today = () => new Date().toLocaleDateString("en-CA")

const open = ref(false)
const concept = ref<InstanceType<typeof TextInput> | null>(null)

const form = useForm({
    date: today(),
    concept: "",
    amount: "",
    name: "",
})

async function show() {
    open.value = true
    await nextTick()
    concept.value?.focus()
}

function submit() {
    form.post(route("replenishments.store"), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            form.date = today()
            open.value = false
        },
    })
}
</script>

<template>
    <button v-if="!open" type="button" class="btn" @click="show">
        Agregar lo que sacaste
    </button>

    <form v-else class="card is-compact space-y-4" @submit.prevent="submit">
        <p class="text-small text-muted">
            Lo que pagaste desde tus apartados sin tarjeta, como una
            transferencia.
        </p>

        <div>
            <InputLabel for="replenishment-concept" value="Concepto" />
            <TextInput
                id="replenishment-concept"
                ref="concept"
                v-model="form.concept"
                class="mt-1 w-full"
                maxlength="255"
                required
            />
            <InputError class="mt-1" :message="form.errors.concept" />
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <InputLabel for="replenishment-date" value="Fecha" />
                <TextInput
                    id="replenishment-date"
                    v-model="form.date"
                    type="date"
                    class="mt-1 w-full"
                    required
                />
                <InputError class="mt-1" :message="form.errors.date" />
            </div>
            <div>
                <InputLabel for="replenishment-amount" value="Importe" />
                <TextInput
                    id="replenishment-amount"
                    v-model="form.amount"
                    type="number"
                    inputmode="decimal"
                    step="0.01"
                    min="0.01"
                    class="mt-1 w-full"
                    required
                />
                <InputError class="mt-1" :message="form.errors.amount" />
            </div>
        </div>

        <div>
            <InputLabel for="replenishment-name" value="Quién paga (opcional)" />
            <TextInput
                id="replenishment-name"
                v-model="form.name"
                class="mt-1 w-full"
                list="replenishment-names"
                maxlength="100"
                placeholder="Nadie: lo repones tú"
            />
            <datalist id="replenishment-names">
                <option v-for="name in names" :key="name" :value="name" />
            </datalist>
            <p class="mt-1 text-note text-muted">
                Si alguien te lo debe, aparece en Quién paga.
            </p>
            <InputError class="mt-1" :message="form.errors.name" />
        </div>

        <div class="flex gap-2">
            <button type="submit" class="btn is-primary" :disabled="form.processing">
                Agregar
            </button>
            <button type="button" class="btn" @click="open = false">
                Cancelar
            </button>
        </div>
    </form>
</template>
