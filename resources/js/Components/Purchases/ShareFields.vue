<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue"
import InputError from "@/Components/InputError.vue"
import TextInput from "@/Components/TextInput.vue"
import TrashIcon from "@/Components/Icons/TrashIcon.vue"
import { useFormat } from "@/format"

export type ShareInput = {
    /** Already there: it keeps what was paid */
    id?: string
    name: string
    amount: string
    /** Paid so far, to show it */
    paid?: number
    /** Not typed by hand: it gets an even part of what's left */
    auto?: boolean
}

const props = defineProps<{
    /** The purchase's amount as typed */
    amount: string
    /** Names already used, to suggest them */
    names: string[]
    errors: Partial<Record<string, string>>
}>()

const shares = defineModel<ShareInput[]>({ required: true })

const { toCurrency } = useFormat()

const toCents = (value: string) => Math.round(Number(value) * 100) || 0

/** What isn't given to anyone: the default, as when nobody is written */
const unassigned = computed(
    () =>
        (toCents(props.amount) -
            shares.value.reduce((sum, share) => sum + toCents(share.amount), 0)) /
        100,
)

const nameInputs = ref<InstanceType<typeof TextInput>[]>([])

/**
 * What nobody typed by hand is split evenly among those not typed: the
 * cents left over go to the first ones.
 */
function split() {
    const autos = shares.value.filter((share) => share.auto)
    if (!autos.length) return

    const typed = shares.value
        .filter((share) => !share.auto)
        .reduce((sum, share) => sum + toCents(share.amount), 0)
    const left = toCents(props.amount) - typed

    if (left <= 0) {
        autos.forEach((share) => (share.amount = ""))
        return
    }

    const each = Math.floor(left / autos.length)
    autos.forEach((share, i) => {
        share.amount = ((each + (i < left % autos.length ? 1 : 0)) / 100).toFixed(2)
    })
}

watch(() => props.amount, split)

/** The new row's name is what's typed next */
async function add() {
    shares.value = [...shares.value, { name: "", amount: "", auto: true }]
    split()
    await nextTick()
    nameInputs.value[shares.value.length - 1]?.focus()
}

defineExpose({ add })

function remove(index: number) {
    shares.value = shares.value.filter((_, i) => i !== index)
    split()
}

/** Typed by hand, it stays: the rest is split among the others */
function typed(share: ShareInput) {
    share.auto = false
    split()
}
</script>

<template>
    <!-- Most purchases have nobody: the form opens it with add() -->
    <div
        v-if="shares.length"
        class="card has-title is-compact space-y-3"
        role="group"
        aria-labelledby="shares-title"
    >
        <p id="shares-title" class="card-title">Quién paga</p>

        <datalist id="share-names">
            <option v-for="name in names" :key="name" :value="name" />
        </datalist>

        <div
            v-for="(share, index) in shares"
            :key="index"
            class="space-y-1"
        >
            <div class="flex items-center gap-2">
                <TextInput
                    ref="nameInputs"
                    type="text"
                    class="block w-full min-w-0 flex-1"
                    list="share-names"
                    placeholder="Nombre"
                    :aria-label="`Nombre de la persona ${index + 1}`"
                    v-model="share.name"
                    required
                />
                <div class="relative w-28 shrink-0">
                    <span
                        class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted text-large"
                        >$</span
                    >
                    <TextInput
                        type="text"
                        inputmode="decimal"
                        class="block w-full pl-8"
                        :aria-label="`Cuánto paga la persona ${index + 1}`"
                        v-model="share.amount"
                        required
                        @input="typed(share)"
                    />
                </div>
                <button
                    type="button"
                    class="btn is-icon shrink-0"
                    @click="remove(index)"
                >
                    <TrashIcon class="size-4" />
                    <span class="sr-only">Quitar a la persona {{ index + 1 }}</span>
                </button>
            </div>
            <p v-if="share.paid" class="text-note text-muted">
                Ya pagó {{ toCurrency(share.paid) }}
            </p>
            <InputError :message="errors[`shares.${index}.name`]" />
            <InputError :message="errors[`shares.${index}.amount`]" />
        </div>

        <InputError :message="errors.shares" />

        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <button type="button" class="link text-small whitespace-nowrap" @click="add">
                Agregar persona
            </button>
            <p class="text-small text-muted whitespace-nowrap">
                Sin asignar: {{ toCurrency(unassigned) }}
            </p>
        </div>
    </div>
</template>
