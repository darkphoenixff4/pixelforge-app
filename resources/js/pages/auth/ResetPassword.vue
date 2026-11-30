<template>
    <extended-form :form="form" :action="store()" :rules="rules" submit-text="Reset Password" submit-type="primary"
                   @validation-failed="onValidationFailed" @server-error="onValidationFailed" :center-actions="true">
        <input-type label="Email" field="email">
            <template #default="{ value, setValue }">
                <el-input
                    disabled
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
        <input-type label="Password" field="password">
            <template #default="{ value, setValue }">
                <el-input
                    type="password"
                    show-password
                    autocomplete="new-password"
                    :passwordrules="passwordRules"
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
        <input-type label="Confirm Password" field="password_confirmation">
            <template #default="{ value, setValue }">
                <el-input
                    type="password"
                    show-password
                    autocomplete="new-password"
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
    </extended-form>
</template>

<script setup lang="ts">
import {useForm} from "@inertiajs/vue3";
import {update as store} from "@/routes/password";
import {z} from "zod";
import ExtendedForm from "@/components/forms/ExtendedForm.vue";
import InputType from "@/components/forms/InputType.vue";

const props = defineProps<{
    token: string,
    email: string,
    passwordRules: string
}>();
const form = useForm({
    token: props.token,
    email: props.email,
    password: "",
    password_confirmation: ""
});
const rules = z.object({
    token: z.string(),
    email: z.email("Please enter a valid email address."),
    password: z.string(),
    password_confirmation: z.string(),
}).refine((data) => data.password === data.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Passwords do not match.',
});

const onValidationFailed = () => {
    form.reset('password', 'password_confirmation');
};

</script>

<style module>
.formAlert {
    margin-bottom: 18px;
}
</style>
