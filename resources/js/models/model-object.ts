export interface ModelCollection<T> {
    data: Array<T>;
    meta: {
        current_page: number;
        per_page: number;
        total: number;
    },
    links: Record<string, string>
}

export interface ModelObject<T> {
    toJson(): T;
    toJSON(): T;
    textIdentifier(): string;
}

export interface ModelClass<T extends ModelObject<J>, J> {
    new (): T;
    fromJson(json: J | null): T;
}

export function convertCollection<T extends ModelObject<U>, U extends object>(model: ModelClass<T, U>, collection: ModelCollection<U>): ModelCollection<T> {
    return {
        ...collection,
        data: collection.data.map((value: U) => model.fromJson(value))
    };
}
