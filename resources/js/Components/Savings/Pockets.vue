<script setup lang="ts">
import type { Money } from "@/types"
import type { Pocket } from "./types"
import { useForm } from "@inertiajs/vue3"
import { computed, nextTick, ref, watch } from "vue"
import { useFormat } from "@/format"
import InputError from "@/Components/InputError.vue"
import TextInput from "@/Components/TextInput.vue"
import PocketRow from "./PocketRow.vue"

const props = defineProps<{
    pockets: Pocket[]
    /** Marked as saved on the cards' charges */
    saved: Money
    /** Owed to the pockets */
    replenish: Money
    /** Left to pay of the closings owed */
    toPay: Money
}>()

const { toCurrency } = useFormat()

const cents = (money: Money | string) => Math.round(Number(money) * 100)

const totalCents = computed(() =>
    props.pockets.reduce((sum, pocket) => sum + cents(pocket.balance), 0),
)

// What's saved is in the pockets, minus what was taken from them
const expectedCents = computed(
    () => cents(props.saved) - cents(props.replenish),
)
const differenceCents = computed(() => totalCents.value - expectedCents.value)

// Each pays its part of what it has; all the same while they're empty
function share(pocket: Pocket): number {
    return totalCents.value > 0
        ? cents(pocket.balance) / totalCents.value
        : 1 / props.pockets.length
}

const amount = ref(String(Number(props.toPay) || ""))
watch(
    () => props.toPay,
    (toPay) => (amount.value = String(Number(toPay) || "")),
)

// In cents, the rounding left to the last one so they add up exactly
const split = computed(() => {
    const total = cents(amount.value || 0)
    let left = total

    return props.pockets.map((pocket, index) => {
        const part =
            index === props.pockets.length - 1
                ? left
                : Math.round(total * share(pocket))
        left -= part

        return { pocket, cents: part }
    })
})

// Adding one
const adding = ref(false)
const nameInput = ref<InstanceType<typeof TextInput> | null>(null)
const form = useForm({ name: "", balance: "" })

async function add() {
    adding.value = true
    await nextTick()
    nameInput.value?.focus()
}

function store() {
    form.post(route("pockets.store"), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            adding.value = false
        },
    })
}
</script>

<template>
    <section class="space-y-4" aria-labelledby="pockets-title">
        <header class="px-1">
            <h3 id="pockets-title" class="section-label text-body">Apartados</h3>
            <p class="text-note text-muted">
                Cuánto tiene cada apartado hoy, según tu banco.
            </p>
        </header>

        <template v-if="pockets.length">
            <dl class="card is-compact grid grid-cols-2 gap-4">
                <div>
                    <dt class="text-note text-muted">En apartados</dt>
                    <dd class="text-large">{{ toCurrency(totalCents / 100) }}</dd>
                </div>
                <div>
                    <dt class="text-note text-muted">Deberían tener</dt>
                    <dd class="text-large">
                        {{ toCurrency(expectedCents / 100) }}
                    </dd>
                </div>
                <div class="col-span-2">
                    <dt class="sr-only">Diferencia</dt>
                    <dd
                        class="text-small"
                        :class="differenceCents === 0 ? 'text-success' : 'text-warning'"
                    >
                        <template v-if="differenceCents === 0">
                            Cuadra con lo guardado.
                        </template>
                        <template v-else-if="differenceCents > 0">
                            Sobran {{ toCurrency(differenceCents / 100) }}: algo
                            guardado sin marcar.
                        </template>
                        <template v-else>
                            Faltan {{ toCurrency(-differenceCents / 100) }}: algo
                            marcado que no está, o salió sin anotarse en "Por
                            reponer".
                        </template>
                    </dd>
                </div>
            </dl>

            <ul class="card is-list">
                <PocketRow
                    v-for="pocket in pockets"
                    :key="pocket.id"
                    :pocket="pocket"
                    :share="share(pocket)"
                />
            </ul>

            <div v-if="pockets.length > 1" class="card is-compact space-y-3">
                <label for="split-amount" class="block font-medium">
                    Repartir un pago
                </label>
                <TextInput
                    id="split-amount"
                    v-model="amount"
                    type="number"
                    inputmode="decimal"
                    step="0.01"
                    min="0"
                    class="w-full"
                />
                <ul class="space-y-1 text-small">
                    <li
                        v-for="part in split"
                        :key="part.pocket.id"
                        class="flex justify-between gap-3"
                    >
                        <span class="truncate">{{ part.pocket.name }} saca</span>
                        <span class="font-semibold">
                            {{ toCurrency(part.cents / 100) }}
                        </span>
                    </li>
                </ul>
            </div>
        </template>

        <form v-if="adding" class="card is-compact space-y-2" @submit.prevent="store">
            <div class="flex items-start gap-2">
                <TextInput
                    ref="nameInput"
                    v-model="form.name"
                    class="min-w-0 flex-1"
                    maxlength="255"
                    placeholder="Nombre"
                    required
                    aria-label="Nombre del apartado"
                />
                <TextInput
                    v-model="form.balance"
                    type="number"
                    inputmode="decimal"
                    step="0.01"
                    min="0"
                    class="w-32"
                    placeholder="Saldo"
                    required
                    aria-label="Cuánto tiene"
                />
            </div>
            <InputError :message="form.errors.name ?? form.errors.balance" />
            <div class="flex gap-2">
                <button type="submit" class="btn is-primary" :disabled="form.processing">
                    Agregar
                </button>
                <button type="button" class="btn" @click="adding = false">
                    Cancelar
                </button>
            </div>
        </form>
        <button v-else type="button" class="btn" @click="add">
            Agregar apartado
        </button>
    </section>
</template>
