@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
<bdi>{{ $presentation->number($value, $precision ?? 2, $locale ?? null) }}</bdi>