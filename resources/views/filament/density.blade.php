{{--
    The density token, spent in the panel.

    The setting has been stored, validated and rendered since the appearance page existed,
    and nothing read it: three options, one panel. A token nothing consumes is a control
    that lies, so this file gives it the same job in the admin that it has on the site -
    the space in a table row - and it is rendered at HEAD_END because it is one rule, not a
    stylesheet.

    The value itself comes from the panel's own :root token block (x-theme-tokens at
    HEAD_START), so this file names no colour and no measurement: it only says which
    elements spend it.
--}}
<style>
    .fi-ta-table .fi-ta-row .fi-ta-cell {
        padding-block: var(--vakproef-density-row);
    }
</style>
