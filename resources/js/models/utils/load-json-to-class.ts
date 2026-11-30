import { isObject, isUndefined } from "lodash";

/** Resolves to A when X and Y are the same type, B otherwise; used to detect `readonly`. */
type IfEquals<X, Y, A = X, B = never> =
    (<G>() => G extends X ? 1 : 2) extends (<G>() => G extends Y ? 1 : 2) ? A : B;

/** Keys present in both U and T that T can be assigned to: not readonly, not a method. */
export type CopyableKeys<T, U> = {
    [K in keyof T & keyof U]-?: T[K] extends (...args: never[]) => unknown
        ? never
        : IfEquals<{ [Q in K]: T[K] }, { -readonly [Q in K]: T[K] }, K>;
}[keyof T & keyof U];

export default function loadJsonToClass<T extends object, U extends object>(
    obj: T,
    json: U | null,
    fields: Array<CopyableKeys<T, U> & keyof T & keyof U>,
): T {
    if (json === null || isUndefined(json)) {
        return obj;
    }
    for (const field of fields) {
        if (!(field in json)) {
            continue;
        }

        const value: unknown = json[field];

        if (isObject(value) && "data" in value) {
            obj[field] = value.data as T[typeof field];
        } else if (!(isObject(value) && "links" in value)) {
            obj[field] = value as T[typeof field];
        }
    }

    return obj;
}
