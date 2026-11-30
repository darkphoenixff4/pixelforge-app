export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';
import { type ToastTypeFlagType } from "@/models/enums/toast-type";

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: ToastTypeFlagType;
    message: string;
};

export type DropdownList = Array<{ value: string, title: string }>;
