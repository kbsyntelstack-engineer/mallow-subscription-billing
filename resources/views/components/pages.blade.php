@props(['of'])
@if ($of->hasPages())
    <p class="pages">
        @if ($of->previousPageUrl()) <a href="{{ $of->previousPageUrl() }}">Previous</a> @endif
        @if ($of->nextPageUrl()) <a href="{{ $of->nextPageUrl() }}">Next</a> @endif
    </p>
@endif
