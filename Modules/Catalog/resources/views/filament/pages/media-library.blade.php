<div class="media-library-page">
    <header class="media-page-header">
        <p class="media-subtitle">Find, reuse and connect your Catalog files.</p>
        <div class="media-actions">
            <x-filament::button color="gray" id="media-retry" hidden>Retry loading</x-filament::button>
            <x-filament::button color="gray" id="media-index" hidden>Check existing files</x-filament::button>
            <x-filament::button color="gray" id="media-index-report" hidden>Download discovery report</x-filament::button>
            <x-filament::button icon="heroicon-m-arrow-up-tray" id="media-upload" hidden>Upload files</x-filament::button>
        </div>
    </header>
    <div id="media-status" class="media-status" role="status" aria-live="polite">Loading Media Library…</div>
    <noscript><p class="media-status is-error">Enable JavaScript to use the Media Library.</p></noscript>

    <div class="media-layout" id="media-workspace" hidden>
        <x-filament::section compact class="media-folders" id="media-folders" heading="Catalog folders" aria-label="Catalog folders">
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="gray" class="media-drawer-close" data-close="media-folders">Close</x-filament::button>
            </x-slot>
            <div class="media-folder-search">
                <x-filament::input.wrapper>
                    <x-filament::input type="search" id="media-folder-search" aria-label="Search Catalog folders" placeholder="Search catalog..." autocomplete="off" spellcheck="false" aria-controls="media-catalog-folders" aria-describedby="media-folder-search-status" />
                </x-filament::input.wrapper>
                <p class="media-muted" id="media-folder-search-status" role="status" aria-live="polite" hidden></p>
            </div>
            <div class="media-folder-list"><button type="button" data-all-folders>All folders</button></div>
            <div class="media-folder-list" id="media-catalog-folders"></div>
        </x-filament::section>

        <x-filament::section compact class="media-results" aria-label="Media files">
            <form id="media-search-form" class="media-toolbar">
                <div class="media-search">
                    <label for="media-search">Search files, SKU or Series</label>
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                        <x-filament::input type="search" id="media-search" placeholder="Search your media..." />
                    </x-filament::input.wrapper>
                </div>
                <x-filament::button type="submit">Search</x-filament::button>
                <x-filament::button color="gray" class="media-mobile-only" id="media-folders-open">Folders</x-filament::button>
            </form>
            <div class="media-toolbar media-filters">
                <div>
                    <label for="media-type">Type</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="media-type">
                            <option value="">All types</option>
                            <option value="image">Images</option>
                            <option value="pdf">PDF</option>
                            <option value="glb">GLB</option>
                            <option value="other">Other</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <label for="media-status-filter">Status</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="media-status-filter">
                            <option value="">All media</option>
                            <option value="unlinked">Unlinked</option>
                            <option value="duplicates">Duplicate content</option>
                            <option value="missing_file">Missing files</option>
                            <option value="integrity_changed">Needs integrity review</option>
                            <option value="trashed">Trash</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <label for="media-sort">Sort</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="media-sort">
                            <option value="uploadedAt">Newest first</option>
                            <option value="filename">Filename</option>
                            <option value="size">File size</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <x-filament::button color="gray" id="media-view-toggle">List view</x-filament::button>
                <x-filament::link tag="button" type="button" id="media-clear-filters">Clear filters</x-filament::link>
            </div>
            <p id="media-breadcrumb" class="media-muted">All folders</p>
            <div class="media-selection-bar">
                <label><x-filament::input.checkbox id="media-select-page" /> Select this page</label>
                <span id="media-selection-count" class="media-muted">0 selected</span>
                <x-filament::button size="sm" id="media-map">Map selected files</x-filament::button>
                <x-filament::button size="sm" color="gray" id="media-csv-map">Map with CSV</x-filament::button>
                <x-filament::button size="sm" color="gray" id="media-review-mapping">Previous mapping batch</x-filament::button>
                <x-filament::link tag="button" type="button" id="media-clear-selection">Clear</x-filament::link>
            </div>
            <div class="media-files" id="media-files" aria-busy="false"></div>
            <div class="media-pagination">
                <x-filament::button color="gray" id="media-previous">Previous</x-filament::button>
                <span id="media-page-label" aria-live="polite"></span>
                <x-filament::button color="gray" id="media-next">Next</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section compact class="media-details" id="media-details" heading="File details" aria-label="File details">
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="gray" class="media-drawer-close" data-close="media-details">Close</x-filament::button>
            </x-slot>
            <div id="media-detail-content"><p class="media-muted">Select a file to preview it and see where it is used.</p></div>
        </x-filament::section>
    </div>
</div>
