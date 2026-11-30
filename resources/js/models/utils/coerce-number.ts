// @flow
"use strict";

export default (value: any, integer: boolean = true): number | null =>
{
    if (value == null) {
        return null;
    }
    return (integer ? parseInt(value, 10) : parseFloat(value));
}
