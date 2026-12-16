# Changelog

All notable changes to `activelayer/laravel` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - Unreleased

### Added

- `ActiveLayer` client and facade: `check()`, `checkInput()`, `checkRequest()`, `feedback()` and `verify()`, with a 2 second timeout, no retries and fail-open by default.
- `Verdict` value object with `isSpam()`, `detectionId()` and `failedOpen()`.
- `NotSpam` validation rule for Form Requests and validators.
- `activelayer.protect` route middleware with `RedirectBackResponder`, `UnprocessableResponder` and `SilentAcceptResponder`, and the `SpamResponder` contract for custom responders.
- `<x-activelayer-signals />` Blade component: the environment, behavioral and honeypot fields of `@activelayer/signals`, and the hook for its script.
- Only the fields of the API contract are sent; unmapped inputs never leave the app.
- `signals.css` and `@activelayerSignalsStyles` for sites whose Content Security Policy forbids inline styles.
- `ProtectsAgainstSpam` trait for Livewire v4 components.
- `SpamProtection` form field for Filament v5.
- `SubmissionChecked` and `SpamDetected` events.
- `ActiveLayer::fake()` with set verdicts and assertions for tests.
- Configurable field map, submission type, IP resolver, responder, timeout and fail-open flag.

[Unreleased]: https://github.com/wayheming/activelayer-laravel/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/wayheming/activelayer-laravel/releases/tag/v0.1.0
