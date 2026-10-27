@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Core locale test fixture</title>
    @include('core::components.presentation-styles')
    <style>
        body {
            font-family: system-ui, sans-serif;
            margin: 1rem;
            text-align: start;
        }

        nav ul {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            padding-inline-start: 1rem;
        }

        form {
            display: grid;
            gap: .75rem;
            max-inline-size: 30rem;
        }

        input,
        button {
            font: inherit;
            padding: .5rem;
        }

        table {
            border-collapse: collapse;
            margin-block: 1rem;
        }

        th,
        td {
            border: 1px solid;
            padding: .5rem;
            text-align: start;
        }

        :focus-visible {
            outline: 3px solid #2563eb;
            outline-offset: 3px;
        }
    </style>
</head>

<body>
    <main>
        <section id="locale-selector">
            @include('core::components.language-switcher')
        </section>
        <output id="active-locale">{{ $resolvedLocale }}</output>
        <p id="localized-message">{{ __('core::messages.welcome', ['application' => 'CrownFalcon']) }}</p>
        <nav aria-label="{{ __('core-presentation-fixture::presentation.navigation') }}">
            <ul>
                <li><a href="#example-form">{{ __('core-presentation-fixture::presentation.form') }}</a></li>
                <li><a href="#example-table">{{ __('core-presentation-fixture::presentation.table') }}</a></li>
            </ul>
        </nav>
        <h1 id="example-form">{{ __('core-presentation-fixture::presentation.form') }}</h1>
        <form method="POST" action="{{ request()->fullUrl() }}" novalidate>
            @csrf
            <label for="example-name">{{ __('core::validation.attributes.name') }}</label>
            <input id="example-name" name="name" value="{{ $formValues['name'] }}">
            <label for="example-email">{{ __('core::validation.attributes.email') }}</label>
            <input id="example-email" type="email" name="email" dir="ltr" value="{{ $formValues['email'] }}">
            <label for="example-amount">{{ __('core-presentation-fixture::presentation.amount') }}</label>
            <input id="example-amount" type="number" name="amount" step="0.01" dir="ltr" value="{{ $formValues['amount'] }}">
            <label for="example-date">{{ __('core-presentation-fixture::presentation.date') }}</label>
            <input id="example-date" type="date" name="date" dir="ltr" value="{{ $formValues['date'] }}">
            @foreach ($validationErrors as $field => $messages)
            <p role="alert" id="error-{{ $field }}">{{ $messages[0] }}</p>
            @endforeach
            <button id="example-submit" type="submit">{{ __('core-presentation-fixture::presentation.validate') }}</button>
        </form>
        <table id="example-table">
            <caption>{{ __('core-presentation-fixture::presentation.table') }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ __('core-presentation-fixture::presentation.name') }}</th>
                    <th scope="col">{{ __('core-presentation-fixture::presentation.amount') }}</th>
                    <th scope="col">{{ __('core-presentation-fixture::presentation.date') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td id="mixed-name"><bdi>{{ $sampleName }}</bdi> <bdi dir="ltr">CF-2026-001</bdi></td>
                    <td id="display-amount">@include('core::components.localized-number', ['value' => $sampleAmount])</td>
                    <td id="display-date">@include('core::components.localized-date', ['value' => $sampleDate, 'withTime' => true])</td>
                </tr>
            </tbody>
        </table>
        <a href="#example-table">
            {{ __('core-presentation-fixture::presentation.next') }}
            <span aria-hidden="true">{{ $presentation->direction() === 'rtl' ? '←' : '→' }}</span>
        </a>
    </main>
</body>

</html>