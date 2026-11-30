export function formatMoney(money: string): string {
    const formatter = new Intl.NumberFormat(undefined, {
        style: "currency",
        currency: "USD",
        minimumFractionDigits: 4,
        maximumFractionDigits: 4,
        roundingMode: "trunc",
    });
    return formatter.format(money as Intl.StringNumericLiteral);
}

export function formatMoneyExact(money: string): string {
    const formatter = new Intl.NumberFormat(undefined, {
        style: "currency",
        currency: "USD",
        minimumFractionDigits: 9,
        maximumFractionDigits: 9,
        roundingMode: "trunc",
    });
    return formatter.format(money as Intl.StringNumericLiteral);
}
