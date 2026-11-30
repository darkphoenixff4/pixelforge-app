<template>
    <extended-form :form="form" :action="store()" :rules="rules" @validation-failed="onValidationFailed"
                   submit-text="Login" submit-type="primary" :center-actions="true">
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
        <input-type label="Remember Me" field="remember">
            <template #default="{ value, setValue }">
                <el-switch
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-switch>
            </template>
        </input-type>
        <template #affix>
            <el-form-item :label-width="0">
                <Link :class="$style.resetPasswordLink" v-if="canResetPassword" :href="request()">Forgot your password?</Link>
            </el-form-item>
        </template>
    </extended-form>
</template>

<script setup lang="ts">
import {useForm, Link} from "@inertiajs/vue3";
import {store} from "@/routes/login";
import {request} from "@/routes/password";
import {z} from "zod";
import ExtendedForm from "@/components/forms/ExtendedForm.vue";
import InputType from "@/components/forms/InputType.vue";

const props = withDefaults(
    defineProps<{
        canResetPassword?: boolean
    }>(), {
        canResetPassword: false
    }
);
const form = useForm({
    email: "",
    password: "",
    remember: false
});
const rules = z.object({
    email: z.email("Please enter a valid email address."),
    password: z.string().min(1, "Please enter your password."),
    remember: z.boolean()
});
const onValidationFailed = () => {
    form.reset('password');
};

</script>

<style module>
.resetPasswordLink {
    display: inline-block;
    margin-inline: auto;
}
</style>
