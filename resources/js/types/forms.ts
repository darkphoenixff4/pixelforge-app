import type {InjectionKey} from "vue";
import type {InertiaForm} from "@inertiajs/vue3";

export type AnyForm = InertiaForm<Record<string, any>>;
export const formKey: InjectionKey<AnyForm> = Symbol('extended-form');
