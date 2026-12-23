<script setup lang="ts">
import type { SavingCharge } from "./types"
import { useForm } from "@inertiajs/vue3"
import { computed, nextTick, ref } from "vue"
import { useFormat } from "@/format"
import InputError from "@/Components/InputError.vue"
import TextInput from "@/Components/TextInput.vue"

const props = defineProps<{
    charge: SavingCharge
    /** Where to save it; a purchase's charge by default */
    url?: string
    /** In the history: when it was put back in full */
    repaidAt?: string
    /** Only shown, as in a tour: its state, nothing to change */
    readonly?: boolean
    /** Someone's part of a purchase: what's marked is what they paid */
    payment?: boolean
}>()

const { toCurrency, toShortDate } = useFormat()

const amount = computed(() => Number(props.charge.amount))
const saved = computed(() => Number(props.charge.saved))
const isRefund = computed(() => props.charge.kind === "refund")
// Refunds can't be saved, read-only cards can't be marked
const canMark = computed(() => !isRefund.value && !props.charge.read_only)
const isSaved = computed(() => amount.value > 0 && saved.value >= amount.value)
const isPartial = computed(() => saved.value > 0 && !isSaved.value)

const form = useForm({
    closing_date: props.charge.closing_date,
    amount: "",
})

function save(value: number | string, checkbox?: HTMLInputElement) {
    form.amount = String(value)
    form.put(props.url ?? route("savings.update", props.charge.purchase_id), {
        preserveScroll: true,
        onSuccess: () => (editing.value = false),
        // The browser already ticked it: when nothing was saved, the props
        // don't change and Vue wouldn't untick it
        onFinish: () => {
            if (checkbox) checkbox.checked = isSaved.value
        },
    })
}

// Saving only part of it
const editing = ref(false)
const partial = ref("")
const input = ref<InstanceType<typeof TextInput> | null>(null)

async function editPartial() {
    partial.value = saved.value ? String(saved.value) : ""
    editing.value = true
    await nextTick()
    input.value?.focus()
}
</script>

<template>
    <li class="py-3 space-y-2">
        <div class="flex items-start gap-3">
            <input
                v-if="canMark"
                :id="`saved-${charge.purchase_id}-${charge.closing_date}`"
                type="checkbox"
                class="checkbox mt-1"
                :checked="isSaved"
                :disabled="form.processing || readonly"
                @change="
                    save(
                        isSaved ? 0 : charge.amount,
                        $event.target as HTMLInputElement,
                    )
                "
            />
            <span v-else class="w-4 shrink-0" />

            <component
                :is="canMark ? 'label' : 'div'"
                :for="canMark ? `saved-${charge.purchase_id}-${charge.closing_date}` : undefined"
                class="min-w-0 flex-1"
            >
                <!-- Saved in full: crossed out, what's left to save stands out -->
                <span
                    class="block truncate font-medium"
                    :class="{ 'text-muted line-through': isSaved }"
                    >{{ charge.concept }}</span
                >
                <span class="block text-small text-muted">
                    {{ toShortDate(charge.date) }}
                    <template v-if="charge.card_name">
                        · {{ charge.card_name }}</template
                    >
                    <template v-if="charge.who"> · paga {{ charge.who }}</template>
                    <template v-if="repaidAt">
                        · repuesto el {{ toShortDate(repaidAt) }}</template
                    >
                    <template v-if="charge.read_only"> · solo lectura</template>
                    <template v-if="isRefund"> · Devolución</template>
                    <template v-else-if="isPartial">
                        · {{ payment ? "pagó" : "guardado" }}
                        {{ toCurrency(saved) }}, faltan
                        {{ toCurrency(amount - saved) }}</template
                    >
                </span>
            </component>

            <p
                class="font-semibold"
                :class="{ 'text-success': isRefund, 'text-muted line-through': isSaved }"
            >
                {{ isRefund ? "+" : ""
                }}{{ toCurrency(Math.abs(amount)) }}
            </p>

            <button
                v-if="canMark && !editing && !readonly"
                type="button"
                class="link text-note shrink-0"
                @click="editPartial"
            >
                Parcial
            </button>

            <slot name="actions" />
        </div>

        <form
            v-if="editing"
            class="flex items-start gap-2 pl-7"
            @submit.prevent="save(partial || 0)"
        >
            <div class="flex-1">
                <TextInput
                    ref="input"
                    v-model="partial"
                    type="number"
                    inputmode="decimal"
                    step="0.01"
                    min="0"
                    :max="amount"
                    class="w-full"
                    :aria-label="
                        payment
                            ? `Cuánto ha pagado de ${charge.concept}`
                            : `Cuánto guardaste de ${charge.concept}`
                    "
                />
                <InputError class="mt-1" :message="form.errors.amount" />
            </div>
            <button type="submit" class="btn is-primary" :disabled="form.processing">
                Guardar
            </button>
            <button type="button" class="btn" @click="editing = false">
                Cancelar
            </button>
        </form>
        <InputError
            v-if="!editing"
            class="pl-7"
            :message="form.errors.amount ?? form.errors.closing_date"
        />
    </li>
</template>
