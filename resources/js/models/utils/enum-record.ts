export interface EnumRecord<T extends number | string> {
    value: T;
    name: string;
    label?: string;
    meta?: Record<string, any>;
}
