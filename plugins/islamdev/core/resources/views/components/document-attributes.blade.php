@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
lang="{{ $presentation->languageTag()}}" dir="{{ $presentation->direction() }}"
