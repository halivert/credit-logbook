<script setup lang="ts">
import InputError from "@/Components/InputError.vue"
import InputLabel from "@/Components/InputLabel.vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import TextInput from "@/Components/TextInput.vue"
import { Link, useForm, usePage } from "@inertiajs/vue3"
import { computed } from "vue"

defineProps<{
    mustVerifyEmail?: Boolean
    pendingEmail?: string | null
    contactEmail?: string | null
    status?: String
}>()

const user = usePage().props.auth.user

const form = useForm({
    name: user.name,
    email: user.email,
    current_password: "",
})

// Changing the email asks for the password; only the name doesn't
const emailChanged = computed(
    () => form.email.trim().toLowerCase() !== user.email.toLowerCase(),
)

const update = () => {
    form.transform((data) =>
        emailChanged.value ? data : { name: data.name, email: data.email },
    ).patch(route("profile.update"), {
        onFinish: () => form.reset("current_password"),
        // The email doesn't change until it's confirmed
        onSuccess: () => (form.email = user.email),
    })
}
</script>

<template>
    <section>
        <header>
            <h2 class="text-large">
                Información de perfil
            </h2>

            <p class="mt-1 text-small text-muted">
                Actualiza la información de tu perfil y correo electrónico.
            </p>
        </header>

        <form
            @submit.prevent="update"
            class="mt-6 space-y-6"
        >
            <div>
                <InputLabel for="name" value="Nombre" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                />

                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Correo electrónico" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    v-model="form.email"
                    required
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div v-if="emailChanged">
                <InputLabel for="email_current_password" value="Contraseña actual" />

                <TextInput
                    id="email_current_password"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.current_password"
                    required
                    autocomplete="current-password"
                />

                <p class="mt-1 text-small text-muted">
                    Para cambiar tu correo, confirma tu contraseña. Te
                    mandaremos un enlace al correo nuevo; el cambio se hace
                    cuando lo abras.
                </p>

                <!-- Whoever controls the previous address can undo the
                     change for a week (the "not me" link): support is the
                     way when it was lost or stolen -->
                <p v-if="contactEmail" class="mt-1 text-small text-muted">
                    Si lo cambias porque perdiste el anterior o alguien más lo
                    usa, escríbenos a
                    <a :href="`mailto:${contactEmail}`" class="link">{{ contactEmail }}</a>:
                    durante una semana, el correo anterior puede deshacer el
                    cambio.
                </p>

                <InputError class="mt-2" :message="form.errors.current_password" />
            </div>

            <div v-if="pendingEmail" class="text-small">
                <p>
                    Falta confirmar <strong>{{ pendingEmail }}</strong> con el
                    enlace que te mandamos ahí. Mientras, sigues entrando con
                    {{ user.email }}. Si no te llegó, vuelve a guardarlo.
                </p>
                <Link
                    :href="route('email-change.cancel')"
                    method="delete"
                    as="button"
                    class="link mt-1"
                    preserve-scroll
                >
                    Cancelar el cambio
                </Link>
            </div>

            <p
                v-if="status && status !== 'verification-link-sent'"
                class="text-small font-medium text-success"
            >
                {{ status }}
            </p>

            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                <p class="text-small mt-2 text-ink">
                    Tu correo no está verificado.
                    <Link
                        :href="route('verification.send')"
                        method="post"
                        as="button"
                        class="link text-small"
                    >
                        Clic aquí para reenviar el correo de verificación.
                    </Link>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="mt-2 font-medium text-small text-success"
                >
                    Un nuevo enlace de verificación ha sido enviado a tu correo
                    electrónico.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">Guardar</PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-small text-muted"
                    >
                        Guardado.
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
