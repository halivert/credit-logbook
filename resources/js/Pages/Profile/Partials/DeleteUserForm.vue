<script setup lang="ts">
import DangerButton from "@/Components/DangerButton.vue"
import InputError from "@/Components/InputError.vue"
import InputLabel from "@/Components/InputLabel.vue"
import Modal from "@/Components/Modal.vue"
import SecondaryButton from "@/Components/SecondaryButton.vue"
import TextInput from "@/Components/TextInput.vue"
import { useFormat } from "@/format"
import { Link, useForm } from "@inertiajs/vue3"
import { nextTick, ref } from "vue"

defineProps<{
    /** When an asked for deletion happens */
    deleteAt?: string | null
    plan: "Free" | "Pro" | "Lifetime" | "Founder"
}>()

const { toDateTime } = useFormat()

const confirmingUserDeletion = ref(false)
const passwordInput = ref<HTMLInputElement | null>(null)

const form = useForm({
    password: "",
})

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true

    nextTick(() => passwordInput.value?.focus())
}

const deleteUser = () => {
    form.delete(route("profile.destroy"), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value?.focus(),
        onFinish: () => {
            form.reset()
        },
    })
}

const closeModal = () => {
    confirmingUserDeletion.value = false

    form.reset()
}
</script>

<template>
    <section class="space-y-6">
        <header>
            <h2 class="text-large">
                Borrar cuenta
            </h2>

            <p class="mt-1 text-small text-muted">
                Se borran para siempre tus tarjetas, compras, pagos,
                conciliaciones y passkeys. Se hace una semana después de
                pedirlo; hasta entonces puedes cancelarlo.
            </p>

            <p
                v-if="plan === 'Lifetime' || plan === 'Founder'"
                class="mt-3 notice is-warning text-small"
            >
                {{
                    plan === "Lifetime"
                        ? "Tu plan de por vida se pierde al borrar la cuenta: no pasa a una cuenta nueva."
                        : "Tu plan gratis de la beta se pierde al borrar la cuenta: no pasa a una cuenta nueva."
                }}
            </p>
        </header>

        <div v-if="deleteAt" class="space-y-3">
            <p class="font-medium text-warning">
                Tu cuenta se borrará el {{ toDateTime(deleteAt) }}.
            </p>
            <Link
                :href="route('account-deletion.destroy')"
                method="delete"
                as="button"
                class="link"
                preserve-scroll
            >
                No borrar mi cuenta
            </Link>
        </div>

        <DangerButton v-else @click="confirmUserDeletion">Borrar cuenta</DangerButton>

        <Modal :show="confirmingUserDeletion" @close="closeModal">
            <div class="p-6">
                <h2
                    class="text-large"
                >
                    ¿Borrar tu cuenta?
                </h2>

                <p class="mt-1 text-small text-muted">
                    En una semana se borran para siempre tus tarjetas,
                    compras, pagos, conciliaciones y passkeys. Te mandaremos
                    un correo para cancelarlo si cambias de opinión. Escribe
                    tu contraseña para confirmar.
                </p>

                <div class="mt-6">
                    <InputLabel
                        for="password"
                        value="Contraseña"
                        class="sr-only"
                    />

                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="mt-1 block w-3/4"
                        placeholder="Contraseña"
                        @keyup.enter="deleteUser"
                    />

                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div class="mt-6 actions justify-end">
                    <SecondaryButton @click="closeModal">
                        Cancelar
                    </SecondaryButton>

                    <DangerButton
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="deleteUser"
                    >
                        Borrar cuenta
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
