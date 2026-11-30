<template>
    <extended-form :form="form" :action="store()" :rules="rules" submit-text="Reset Password" submit-type="primary"
                   :center-actions="true">
        <input-type label="Email" field="email">
            <template #default="{ value, setValue }">
                <el-input
                    :model-value="value"
                    @update:modelValue="(newValue: any) => setValue(newValue)"></el-input>
            </template>
        </input-type>
    </extended-form>
</template>

<script setup lang="ts">
import {useForm, Link} from "@inertiajs/vue3";
import {email as store} from "@/routes/password";
import {z} from "zod";
import ExtendedForm from "@/components/forms/ExtendedForm.vue";
import InputType from "@/components/forms/InputType.vue";

const form = useForm({
    email: "",
});
const rules = z.object({
    email: z.email("Please enter a valid email address."),
});

</script>

<style module>
</style>
