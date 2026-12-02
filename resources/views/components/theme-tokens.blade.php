{{--
    The theme, rendered once per page as CSS custom properties.

    Every value comes from the validated token set (theme/ThemeTokens.php) and is
    escaped like any other output: there is no {!! !!} here and there is no way for
    a token to become markup. A stylesheet may use these names and no others.
--}}
<style>
    :root {
@foreach ($tokens->cssVariables() as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
    }
</style>
