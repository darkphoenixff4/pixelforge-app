<template>
    <extended-form :form="form" :action="store()" :rules="rules" @validation-failed="onValidationFailed"
                   submit-text="Register" submit-type="primary" :center-actions="true">
        <input-type label="Name" field="name">
            <template #default="{ value, setValue }">
                <el-input
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
        <input-type label="Email" field="email">
            <template #default="{ value, setValue }">
                <el-input
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
        <input-type label="Password" field="password">
            <template #default="{ value, setValue }">
                <el-input
                    type="password"
                    show-password
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
        <input-type label="Confirm Password" field="password_confirmation">
            <template #default="{ value, setValue }">
                <el-input
                    type="password"
                    show-password
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
    </extended-form>
</template>

<script setup lang="ts">
import {useForm, Link} from "@inertiajs/vue3";
import {store} from "@/routes/register";
import {z} from "zod";
import ExtendedForm from "@/components/forms/ExtendedForm.vue";
import InputType from "@/components/forms/InputType.vue";

const props = withDefaults(
    defineProps<{
        canResetPassword?: boolean,
        status: string|null
    }>(), {
        canResetPassword: false
    }
);
const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});
const rules = z.object({
    name: z.string().min(1, 'Please enter your name.').max(255),
    email: z.email('Please enter a valid email address.').max(255),
    password: z.string().min(8, 'Password must be at least 8 characters.'),
    password_confirmation: z.string(),
}).refine((data) => data.password === data.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Passwords do not match.',
});
const onValidationFailed = () => {
    form.reset('password');
};

</script>

<style module>
</style>
