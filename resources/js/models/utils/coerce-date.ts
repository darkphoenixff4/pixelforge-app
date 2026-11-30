// @flow
"use strict";

import { DateTime } from "luxon";
import { isDate, isString } from "lodash";

export default (value: any, format: string = "iso"): DateTime | null => {
    if (value == null) {
        return null;
    }
    if (value instanceof DateTime) {
        return value;
    }
    if (isDate(value)) {
        return DateTime.fromJSDate(value);
    }
    if (isString(value)) {
        if (format === "iso") {
            return DateTime.fromISO(value);
        }
        return DateTime.fromRFC2822(value);
    }
    return DateTime.fromMillis(value);
};
