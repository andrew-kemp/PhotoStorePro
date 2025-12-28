/**
 * PhotoStore Pro - Store JavaScript
 * Handles basket management, photo ordering, and checkout functionality
 */

(function($) {
    'use strict';

    // Store state
    let basket = [];
    let currentPhotoData = null;
    let allPhotos = [];
    let currentPage = 1;
    let photosPerPage = 10;
    let currentModalImageIndex = -1;
    let modalPhotoData = null;
    let favorites = [];
    let showingFavoritesOnly = false;
    let searchTerm = '';

    // Price configurations - now loaded from WordPress
    const printPrices = storePricing.prices;
    const panoramicPrices = storePricing.panoramic_prices;
    const sizePrices = storePricing.size_prices;
    const panoSizePrices = storePricing.pano_size_prices;
    const postageRate = storePricing.postage_rate;
    const freeDeliveryThreshold = storePricing.free_delivery_threshold;
    const currencySymbol = storePricing.currency_symbol;
    const panoramicPhotos = storePricing.panoramic_photos;

    /**
     * Initialize store functionality
     */
    function initStore() {
        bindEvents();
        loadBasketFromStorage();
        loadFavoritesFromStorage();
        updateBasketDisplay();
        updateFavoritesDisplay();
        
        // Load saved view preference or default to medium
        const savedView = localStorage.getItem('preferredViewSize') || 'medium';
        loadViewPreference(savedView);
        
        initPagination();
    }
    
    /**
     * Load and apply saved view preference
     */
    function loadViewPreference(size) {
        const gallery = $('.store-gallery');
        
        // Update active button
        $('.view-size-btn').removeClass('active');
        $('.view-size-btn[data-size="' + size + '"]').addClass('active');
        
        // Update grid class
        gallery.removeClass('view-small view-medium view-large');
        gallery.addClass('view-' + size);
        
        // Set photos per page based on size
        switch(size) {
            case 'small':
                photosPerPage = 16;
                break;
            case 'medium':
                photosPerPage = 9;
                break;
            case 'large':
                photosPerPage = 6;
                break;
            default:
                photosPerPage = 9;
        }
    }

    /**
     * Bind all event handlers
     */
    function bindEvents() {
        // Photo viewing
        $(document).on('click', '.view-photo', handleViewPhoto);
        
        // Photo ordering
        $(document).on('click', '.order-photo', handleOrderPhoto);
        
        // Modal controls
        $(document).on('click', '.modal-close', closeModals);
        $(document).on('click', '.image-modal, .order-modal, .checkout-modal', function(e) {
            if (e.target === this) {
                closeModals();
            }
        });
        
        // Modal navigation
        $('#modal-prev-btn').on('click', showPreviousImage);
        $('#modal-next-btn').on('click', showNextImage);
        $('#modal-add-to-basket').on('click', addToBasketFromModal);
        
        // Basket controls
        $('#view-basket').on('click', showBasket);
        $('#close-basket').on('click', hideBasket);
        $('#clear-basket').on('click', clearBasket);
        $('#checkout-btn').on('click', showCheckout);
        
        // Order form controls
        $('#print-type').on('change', updatePrintOptions);
        $('#print-size').on('change', calculatePrice);
        $('#panoramic-checkbox').on('change', togglePanoramicSizes);
        $('#add-to-basket').on('click', addToBasket);
        
        // Remove items from basket
        $(document).on('click', '.remove-item', removeFromBasket);
        
        // Checkout form
        $('#checkout-form').on('submit', handleCheckout);
        
        // Escape key to close modals, arrow keys for navigation
        $(document).on('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModals();
            } else if ($('#image-modal').is(':visible')) {
                if (e.key === 'ArrowLeft') {
                    e.preventDefault();
                    showPreviousImage();
                } else if (e.key === 'ArrowRight') {
                    e.preventDefault();
                    showNextImage();
                }
            }
        });
        
        // Pagination controls
        $('#photos-per-page').on('change', changePhotosPerPage);
        $('#prev-page').on('click', previousPage);
        $('#next-page').on('click', nextPage);
        $(document).on('click', '.page-number', goToPage);
        
        // View size controls - use event delegation
        $(document).on('click', '.view-size-btn', changeViewSize);
        
        // Search functionality
        $('#photo-search').on('input', handleSearch);
        $('#photo-search').on('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $(this).blur(); // Dismiss keyboard on mobile and confirm search
            }
        });
        $('#clear-search').on('click', clearSearch);
        
        // Keyboard shortcut: Press "/" to focus search
        $(document).on('keydown', function(e) {
            // Check if "/" is pressed and we're not already in an input field
            if (e.key === '/' && !$(e.target).is('input, textarea')) {
                e.preventDefault();
                $('#photo-search').focus();
            }
        });
        
        // Hide keyboard hint when search is focused
        $('#photo-search').on('focus', function() {
            $('.search-shortcut-hint').css('opacity', '0');
        }).on('blur', function() {
            if (!$(this).val()) {
                $('.search-shortcut-hint').css('opacity', '0.6');
            }
        });
    }

    /**
     * Handle photo search
     */
    function handleSearch() {
        searchTerm = $(this).val().toLowerCase().trim();
        
        // Show/hide clear button
        if (searchTerm) {
            $('#clear-search').show();
        } else {
            $('#clear-search').hide();
        }
        
        // Filter photos
        filterPhotosBySearch();
        currentPage = 1;
        updatePagination();
    }
    
    /**
     * Clear search
     */
    function clearSearch() {
        $('#photo-search').val('');
        searchTerm = '';
        $('#clear-search').hide();
        filterPhotosBySearch();
        currentPage = 1;
        updatePagination();
    }
    
    /**
     * Filter photos by search term
     */
    function filterPhotosBySearch() {
        // Get all photo items
        const allPhotoElements = $('.photo-item').toArray();
        
        if (!searchTerm) {
            // No search - include all photos
            allPhotos = allPhotoElements;
            return;
        }
        
        // Filter photos based on search term
        allPhotos = allPhotoElements.filter(function(photoEl) {
            const $photo = $(photoEl);
            const title = ($photo.find('h4').text() || '').toLowerCase();
            const caption = ($photo.data('caption') || '').toLowerCase();
            
            return title.includes(searchTerm) || caption.includes(searchTerm);
        });
    }

    /**
     * Force close all modals
     */
    function closeModals() {
        // Close all modal types with fadeOut
        $('#image-modal, #order-modal, #checkout-modal').fadeOut(300, function() {
            $(this).hide();
        });
        $('#basket-summary').fadeOut(300);
        
        // Remove any modal classes and overlays
        $('body').removeClass('modal-open');
        $('.modal-backdrop, .modal-overlay').remove();
    }

    /**
     * Initialize pagination system
     */
    function initPagination() {
        // Get all photo items
        allPhotos = $('.photo-item').toArray();
        
        // Generate dynamic pagination options based on total photos
        generatePaginationOptions();
        
        // Set initial pagination
        updatePagination();
    }
    
    /**
     * Generate dynamic pagination options based on total photo count
     * Creates options in multiples of the current block size
     */
    function generatePaginationOptions() {
        // Use the total count of all photos (not filtered)
        const totalPhotos = allPhotos.length;
        
        // Determine block size based on current view
        let blockSize = 9; // default medium
        if ($('.store-gallery').hasClass('view-small')) blockSize = 16;
        else if ($('.store-gallery').hasClass('view-large')) blockSize = 6;
        
        const options = [];
        
        // Generate options in multiples of block size
        for (let i = blockSize; i < totalPhotos; i += blockSize) {
            options.push(i);
            if (options.length >= 5) break; // Limit to 5 options
        }
        
        // Always add "All" option
        options.push(totalPhotos);
        
        const select = $('#photos-per-page');
        select.empty();
        
        options.forEach(value => {
            const isAll = value === totalPhotos;
            const text = isAll ? `All (${value})` : value;
            const selected = value === photosPerPage ? ' selected' : '';
            select.append(`<option value="${value}"${selected}>${text}</option>`);
        });
    }

    /**
     * Update pagination display and controls
     */
    function updatePagination() {
        // Show loading state
        showLoadingState();
        
        // Get photos that should be included based on current filter
        // Don't filter by :visible since we hide/show for pagination
        let photosToPage = allPhotos;
        
        // If showing favorites, filter to only favorited photos
        if (showingFavoritesOnly) {
            photosToPage = allPhotos.filter(p => {
                const photoId = $(p).data('unique-name');
                return favorites.includes(photoId);
            });
        }
        
        const totalPhotos = photosToPage.length;
        const totalPages = Math.ceil(totalPhotos / photosPerPage);
        
        // Small delay to show loading state
        setTimeout(function() {
            // Hide all photos first
            $('.photo-item').hide();
            
            // Show photos for current page
            const startIndex = (currentPage - 1) * photosPerPage;
            const endIndex = Math.min(startIndex + photosPerPage, totalPhotos);
            
            for (let i = startIndex; i < endIndex; i++) {
                $(photosToPage[i]).show();
            }
            
            // Update pagination info
            const displayCount = endIndex - startIndex;
            $('#pagination-info').text(`Showing ${totalPhotos > 0 ? startIndex + 1 : 0}-${endIndex} of ${totalPhotos} photos`);
            $('#photo-count-display').text(`Showing ${displayCount} of ${totalPhotos} photos`);
            
            // Update pagination controls
            $('#prev-page').prop('disabled', currentPage <= 1);
            $('#next-page').prop('disabled', currentPage >= totalPages);
            
            // Generate page numbers
            generatePageNumbers(totalPages);
            
            // Hide loading state
            hideLoadingState();
        }, 200);
    }
    
    /**
     * Show loading state
     */
    function showLoadingState() {
        $('#gallery-loading').fadeIn(150);
    }
    
    /**
     * Hide loading state
     */
    function hideLoadingState() {
        $('#gallery-loading').fadeOut(150);
    }

    /**
     * Generate page number buttons
     */
    function generatePageNumbers(totalPages) {
        let pageNumbersHtml = '';
        
        // Show max 5 page numbers around current page
        let startPage = Math.max(1, currentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        
        // Adjust start if we're near the end
        if (endPage - startPage < 4) {
            startPage = Math.max(1, endPage - 4);
        }
        
        // First page
        if (startPage > 1) {
            pageNumbersHtml += '<button class="page-number" data-page="1">1</button>';
            if (startPage > 2) {
                pageNumbersHtml += '<span class="page-ellipsis">...</span>';
            }
        }
        
        // Page range
        for (let i = startPage; i <= endPage; i++) {
            const isActive = i === currentPage ? ' active' : '';
            pageNumbersHtml += `<button class="page-number${isActive}" data-page="${i}">${i}</button>`;
        }
        
        // Last page
        if (endPage < totalPages) {
            if (endPage < totalPages - 1) {
                pageNumbersHtml += '<span class="page-ellipsis">...</span>';
            }
            pageNumbersHtml += `<button class="page-number" data-page="${totalPages}">${totalPages}</button>`;
        }
        
        $('#page-numbers').html(pageNumbersHtml);
    }

    /**
     * Change photos per page
     */
    function changePhotosPerPage() {
        photosPerPage = parseInt($(this).val());
        currentPage = 1; // Reset to first page
        updatePagination();
    }
    
    /**
     * Change view size (small/medium/large)
     */
    function changeViewSize() {
        const size = $(this).data('size');
        const gallery = $('.store-gallery');
        
        console.log('[VIEW SIZE] Changing to:', size);
        console.log('[VIEW SIZE] Gallery element:', gallery.length);
        
        // Save preference to localStorage
        localStorage.setItem('preferredViewSize', size);
        
        // Update active button
        $('.view-size-btn').removeClass('active');
        $(this).addClass('active');
        
        // Update grid class
        gallery.removeClass('view-small view-medium view-large');
        gallery.addClass('view-' + size);
        
        console.log('[VIEW SIZE] Grid classes:', gallery.attr('class'));
        
        // Set appropriate photos per page based on size (in logical blocks)
        let newPhotosPerPage;
        switch(size) {
            case 'small':
                newPhotosPerPage = 16; // 4x4 grid
                break;
            case 'medium':
                newPhotosPerPage = 9; // 3x3 grid
                break;
            case 'large':
                newPhotosPerPage = 6; // 2x3 grid
                break;
            default:
                newPhotosPerPage = 9;
        }
        
        photosPerPage = newPhotosPerPage;
        currentPage = 1;
        
        console.log('[VIEW SIZE] New photos per page:', photosPerPage);
        
        // Regenerate options and update pagination
        generatePaginationOptions();
        updatePagination();
    }

    /**
     * Go to previous page
     */
    function previousPage() {
        if (currentPage > 1) {
            currentPage--;
            updatePagination();
            scrollToTop();
        }
    }

    /**
     * Go to next page
     */
    function nextPage() {
        const totalPages = Math.ceil(allPhotos.length / photosPerPage);
        if (currentPage < totalPages) {
            currentPage++;
            updatePagination();
            scrollToTop();
        }
    }

    /**
     * Go to specific page
     */
    function goToPage(e) {
        const page = parseInt($(this).data('page'));
        if (page !== currentPage) {
            currentPage = page;
            updatePagination();
            scrollToTop();
        }
    }

    /**
     * Scroll to top of gallery
     */
    function scrollToTop() {
        $('.store-gallery').get(0).scrollIntoView({ behavior: 'smooth' });
    }

    /**
     * Handle photo viewing
     */
    function handleViewPhoto(e) {
        e.preventDefault();
        const photoItem = $(this).closest('.photo-item');
        const imageUrl = $(this).data('image');
        // Prefer caption stored on the photo-item, fall back to data-title
        const caption = $(this).closest('.photo-item').data('caption') || $(this).data('title');
        const title = caption;
        const uniqueName = photoItem.data('unique-name');
        
        // Find current image index in visible photos
        const visiblePhotos = $('.photo-item:visible');
        currentModalImageIndex = visiblePhotos.index(photoItem);
        
        // Set modal photo data
        modalPhotoData = {
            id: photoItem.data('image-id'),
            uniqueName: uniqueName,
            title: title,
            imageUrl: imageUrl,
            fullUrl: photoItem.find('img').data('full'),
            displayUrl: photoItem.find('img').data('display') || imageUrl
        };
        
        // Use the display version (watermarked + reduced quality)
        const displayUrl = modalPhotoData.displayUrl;
        const img = new Image();
        img.onload = function() {
            displayModalImage(displayUrl, title);
        };
        img.onerror = function() {
            // Fallback to original image if display version doesn't exist
            console.log('Display image not found, using original');
            displayModalImage(imageUrl, title);
        };
        img.src = displayUrl;
        updateNavigationButtons();
        updateFavoritesDisplay();
        $('#image-modal').css('display', 'flex').hide().fadeIn(300);
    }
    
    /**
     * Display image in modal
     */
    function displayModalImage(imageUrl, title) {
        const img = $('#modal-image');
        
        // Remove any existing orientation classes
        img.removeClass('portrait landscape');
        
        // Set image source and title
        img.attr('src', imageUrl).attr('alt', title);
            $('.modal-title').text(title);
        
        // Detect image orientation when loaded
        img.off('load.orientation').on('load.orientation', function() {
            const naturalWidth = this.naturalWidth;
            const naturalHeight = this.naturalHeight;
            
            // Determine orientation and add appropriate class
            if (naturalHeight > naturalWidth) {
                // Portrait image
                $(this).addClass('portrait');
            } else {
                // Landscape image
                $(this).addClass('landscape');
            }
        });
        
        // Trigger load event if image is already cached
        if (img[0].complete) {
            img.trigger('load.orientation');
        }
    }
    
    /**
     * Update navigation button states
     */
    function updateNavigationButtons() {
        const visiblePhotos = $('.photo-item:visible');
        const totalVisible = visiblePhotos.length;
        
        $('#modal-prev-btn').prop('disabled', currentModalImageIndex <= 0);
        $('#modal-next-btn').prop('disabled', currentModalImageIndex >= totalVisible - 1);
    }
    
    /**
     * Show previous image
     */
    function showPreviousImage() {
        const visiblePhotos = $('.photo-item:visible');
        if (currentModalImageIndex > 0) {
            currentModalImageIndex--;
            const prevPhoto = $(visiblePhotos[currentModalImageIndex]);
            const imageUrl = prevPhoto.find('.view-photo').data('image');
            const prevCaption = prevPhoto.data('caption') || prevPhoto.find('.view-photo').data('title');
            const title = prevCaption;
            
            // Update modal photo data
            modalPhotoData = {
                id: prevPhoto.data('image-id'),
                uniqueName: prevPhoto.data('unique-name'),
                title: title,
                imageUrl: imageUrl,
                fullUrl: prevPhoto.find('img').data('full'),
                displayUrl: prevPhoto.find('img').data('display') || imageUrl
            };
            
            // Use the display version (watermarked + reduced quality)
            const displayUrl = modalPhotoData.displayUrl;
            const img = new Image();
            img.onload = function() {
                displayModalImage(displayUrl, title);
            };
            img.onerror = function() {
                // Fallback to original image if display version doesn't exist
                console.log('Display image not found, using original');
                displayModalImage(imageUrl, title);
            };
            img.src = displayUrl;
            updateNavigationButtons();
            updateModalFavoriteButton();
        }
    }
    
    /**
     * Show next image
     */
    function showNextImage() {
        const visiblePhotos = $('.photo-item:visible');
        if (currentModalImageIndex < visiblePhotos.length - 1) {
            currentModalImageIndex++;
            const nextPhoto = $(visiblePhotos[currentModalImageIndex]);
            const imageUrl = nextPhoto.find('.view-photo').data('image');
            const nextCaption = nextPhoto.data('caption') || nextPhoto.find('.view-photo').data('title');
            const title = nextCaption;
            
            // Update modal photo data
            modalPhotoData = {
                id: nextPhoto.data('image-id'),
                uniqueName: nextPhoto.data('unique-name'),
                title: title,
                imageUrl: imageUrl,
                fullUrl: nextPhoto.find('img').data('full'),
                displayUrl: nextPhoto.find('img').data('display') || imageUrl
            };
            
            // Use the display version (watermarked + reduced quality)
            const displayUrl = modalPhotoData.displayUrl;
            const img = new Image();
            img.onload = function() {
                displayModalImage(displayUrl, title);
            };
            img.onerror = function() {
                // Fallback to original image if display version doesn't exist
                console.log('Display image not found, using original');
                displayModalImage(imageUrl, title);
            };
            img.src = displayUrl;
            updateNavigationButtons();
            updateModalFavoriteButton();
        }
    }
    
    /**
     * Add to basket from modal
     */
    function addToBasketFromModal() {
        if (!modalPhotoData) return;
        
        currentPhotoData = modalPhotoData;
        showOrderModal();
    }
    
    /**
     * Show order modal
     */
    function showOrderModal() {
        $('#order-photo-preview').attr('src', currentPhotoData.imageUrl);
        $('#order-photo-title').text(currentPhotoData.title);
        $('#order-photo-id').text('ID: ' + currentPhotoData.uniqueName);
        
        // Force complete reset of add to basket button
        const addButton = $('#add-to-basket');
        addButton.removeClass('added-state')
                 .attr('style', '') // Clear all inline styles
                 .text('Add to Basket')
                 .prop('disabled', false);
        
        // Clear any existing timeouts
        if (window.addToBasketTimeout) {
            clearTimeout(window.addToBasketTimeout);
        }
        
        // Reset form and clear any previous indicators
        $('.panoramic-indicator').remove();
        $('#print-type').val('digital');
        $('#size-group').hide(); // Initially hide size group
        
        // Check if photo is marked as panoramic in admin
        const isPanoramicPhoto = panoramicPhotos.includes(currentPhotoData.uniqueName);
        
        if (isPanoramicPhoto) {
            // Hide checkbox group and show panoramic indicator
            $('.panoramic-checkbox-group').hide();
            $('#order-photo-title').after('<p class="panoramic-indicator" style="color: #0073aa; font-weight: 600; margin: 5px 0;"><span class="dashicons dashicons-format-image"></span> Panoramic Photo</p>');
            $('#panoramic-checkbox').prop('checked', true);
            $('#print-size').val('12x4');
            togglePanoramicSizes();
        } else {
            // Hide checkbox for standard photos too - no manual override needed
            $('.panoramic-checkbox-group').hide();
            $('.panoramic-indicator').remove();
            $('#panoramic-checkbox').prop('checked', false);
            $('#print-size').val('6x4');
            togglePanoramicSizes();
        }
        
        updatePrintOptions();
        
        $('#order-modal').fadeIn(300);
    }

    /**
     * Handle photo ordering
     */
    function handleOrderPhoto(e) {
        e.preventDefault();
        const photoItem = $(this).closest('.photo-item');
        const imageId = photoItem.data('image-id');
        const uniqueName = photoItem.data('unique-name');
        const imageUrl = photoItem.find('img').attr('src');
        // Prefer caption metadata; otherwise use visible title
        const title = photoItem.data('caption') || photoItem.find('h4').text();
        
        currentPhotoData = {
            id: imageId,
            uniqueName: uniqueName,
            title: title,
            imageUrl: imageUrl
        };
        
        // Populate order modal
        $('#order-photo-preview').attr('src', imageUrl).attr('alt', title);
        $('#order-photo-title').text(title);
        $('#order-photo-id').text('ID: ' + uniqueName);
        
        // Force complete reset of add to basket button
        const addButton = $('#add-to-basket');
        addButton.removeClass('added-state')
                 .attr('style', '') // Clear all inline styles
                 .text('Add to Basket')
                 .prop('disabled', false);
        
        // Clear any existing timeouts
        if (window.addToBasketTimeout) {
            clearTimeout(window.addToBasketTimeout);
        }
        
        // Reset form and clear any previous indicators
        $('.panoramic-indicator').remove();
        $('#print-type').val('digital');
        $('#size-group').hide(); // Initially hide size group
        
        // Check if photo is marked as panoramic in admin
        const isPanoramicPhoto = panoramicPhotos.includes(uniqueName);
        
        if (isPanoramicPhoto) {
            // Hide checkbox group and show panoramic indicator
            $('.panoramic-checkbox-group').hide();
            $('#order-photo-title').after('<p class="panoramic-indicator" style="color: #0073aa; font-weight: 600; margin: 5px 0;"><span class="dashicons dashicons-format-image"></span> Panoramic Photo</p>');
            $('#panoramic-checkbox').prop('checked', true);
            $('#print-size').val('12x4');
            togglePanoramicSizes();
        } else {
            // Hide checkbox for standard photos too - no manual override needed
            $('.panoramic-checkbox-group').hide();
            $('.panoramic-indicator').remove();
            $('#panoramic-checkbox').prop('checked', false);
            $('#print-size').val('6x4');
            togglePanoramicSizes();
        }
        
        updatePrintOptions();
        
        $('#order-modal').fadeIn(300);
    }

    /**
     * Update print options based on type
     */
    function updatePrintOptions() {
        const printType = $('#print-type').val();
        const sizeGroup = $('#size-group');
        const isPanoramic = $('#panoramic-checkbox').is(':checked');
        
        // Update print type dropdown with correct pricing
        updatePrintTypeDropdown(isPanoramic);
        
        if (printType === 'digital') {
            sizeGroup.hide();
        } else {
            sizeGroup.show();
            
            // Set default size to smallest included size
            if (isPanoramic && $('#print-size').val() === '') {
                $('#print-size').val('12x4');
            } else if (!isPanoramic && $('#print-size').val() === '') {
                $('#print-size').val('6x4');
            }
        }
        
        calculatePrice();
    }

    /**
     * Update print type dropdown with correct pricing
     */
    function updatePrintTypeDropdown(isPanoramic) {
        const dropdown = $('#print-type');
        const currentValue = dropdown.val();
        const prices = isPanoramic ? panoramicPrices : printPrices;
        
        dropdown.empty();
        dropdown.append(`<option value="digital">Digital Download - ${currencySymbol}${prices.digital.toFixed(2)}</option>`);
        dropdown.append(`<option value="print-unframed">Print (Unframed) - ${currencySymbol}${prices['print-unframed'].toFixed(2)}</option>`);
        dropdown.append(`<option value="print-framed">Print (Framed) - ${currencySymbol}${prices['print-framed'].toFixed(2)}</option>`);
        
        // Restore selected value
        dropdown.val(currentValue);
    }

    /**
     * Calculate and display price
     */
    function calculatePrice() {
        const printType = $('#print-type').val();
        const printSize = $('#print-size').val();
        const isPanoramic = $('#panoramic-checkbox').is(':checked');
        
        // Use panoramic prices or regular prices based on photo type
        let price = isPanoramic ? (panoramicPrices[printType] || 0) : (printPrices[printType] || 0);
        
        // Add size costs for prints (not digital downloads)
        if (printType !== 'digital') {
            if (isPanoramic && panoSizePrices[printSize]) {
                price += panoSizePrices[printSize];
            } else if (!isPanoramic && sizePrices[printSize]) {
                price += sizePrices[printSize];
            }
        }
        
        $('#item-price').text(price.toFixed(2));
    }

    /**
     * Toggle between standard and panoramic size options
     */
    function togglePanoramicSizes() {
        const isPanoramic = $('#panoramic-checkbox').is(':checked');
        const sizeSelect = $('#print-size');
        const currentVal = sizeSelect.val();
        
        // Update print type dropdown with correct pricing
        updatePrintTypeDropdown(isPanoramic);
        
        // Clear all options
        sizeSelect.empty();
        
        if (isPanoramic) {
            // Add only panoramic sizes
            sizeSelect.append($('<option>', {
                value: '12x4',
                text: '12" x 4" - ' + (panoSizePrices['12x4'] > 0 ? '+' + currencySymbol + panoSizePrices['12x4'].toFixed(2) : 'No extra charge'),
                class: 'panoramic-size'
            }));
            sizeSelect.append($('<option>', {
                value: '18x6',
                text: '18" x 6" - +' + currencySymbol + panoSizePrices['18x6'].toFixed(2),
                class: 'panoramic-size'
            }));
            sizeSelect.append($('<option>', {
                value: '24x8',
                text: '24" x 8" - +' + currencySymbol + panoSizePrices['24x8'].toFixed(2),
                class: 'panoramic-size'
            }));
            sizeSelect.append($('<option>', {
                value: '36x12',
                text: '36" x 12" - +' + currencySymbol + panoSizePrices['36x12'].toFixed(2),
                class: 'panoramic-size'
            }));
            sizeSelect.append($('<option>', {
                value: '48x16',
                text: '48" x 16" - +' + currencySymbol + panoSizePrices['48x16'].toFixed(2),
                class: 'panoramic-size'
            }));
            
            // Set to first panoramic size or keep current if valid
            if (currentVal && ['12x4', '18x6', '24x8', '36x12', '48x16'].includes(currentVal)) {
                sizeSelect.val(currentVal);
            } else {
                sizeSelect.val('12x4');
            }
        } else {
            // Add only standard sizes
            sizeSelect.append($('<option>', {
                value: '6x4',
                text: '6" x 4" - ' + (sizePrices['6x4'] > 0 ? '+' + currencySymbol + sizePrices['6x4'].toFixed(2) : 'No extra charge'),
                class: 'standard-size'
            }));
            sizeSelect.append($('<option>', {
                value: '8x6',
                text: '8" x 6" - +' + currencySymbol + sizePrices['8x6'].toFixed(2),
                class: 'standard-size'
            }));
            sizeSelect.append($('<option>', {
                value: '10x8',
                text: '10" x 8" - +' + currencySymbol + sizePrices['10x8'].toFixed(2),
                class: 'standard-size'
            }));
            sizeSelect.append($('<option>', {
                value: '12x8',
                text: '12" x 8" - +' + currencySymbol + sizePrices['12x8'].toFixed(2),
                class: 'standard-size'
            }));
            sizeSelect.append($('<option>', {
                value: '16x12',
                text: '16" x 12" - +' + currencySymbol + sizePrices['16x12'].toFixed(2),
                class: 'standard-size'
            }));
            sizeSelect.append($('<option>', {
                value: '20x16',
                text: '20" x 16" - +' + currencySymbol + sizePrices['20x16'].toFixed(2),
                class: 'standard-size'
            }));
            
            // Set to first standard size or keep current if valid
            if (currentVal && ['6x4', '8x6', '10x8', '12x8', '16x12', '20x16'].includes(currentVal)) {
                sizeSelect.val(currentVal);
            } else {
                sizeSelect.val('6x4');
            }
        }
        
        // Recalculate price
        calculatePrice();
    }

    /**
     * Add item to basket
     */
    function addToBasket() {
        if (!currentPhotoData) return;
        
        // Validate that we have valid pricing
        const price = parseFloat($('#item-price').text());
        if (isNaN(price) || price <= 0) {
            alert('Error: Invalid price. Please try again.');
            return;
        }
        
        const printType = $('#print-type').val();
        const printSize = $('#print-size').val();
        const isPanoramic = $('#panoramic-checkbox').is(':checked');
        
        const item = {
            id: Date.now(), // Unique basket item ID
            photoId: currentPhotoData.id,
            uniqueName: currentPhotoData.uniqueName,
            title: currentPhotoData.title,
            imageUrl: currentPhotoData.imageUrl,
            printType: printType,
            printSize: printSize,
            isPanoramic: isPanoramic,
            price: price
        };
        
        // Add to basket immediately
        basket.push(item);
        saveBasketToStorage();
        updateBasketDisplay();
        
        // Button feedback
        const addButton = $('#add-to-basket');
        addButton.css('background-color', '#28a745')
                 .text('✓ Added!')
                 .prop('disabled', true);
        
        // Show notification immediately
        showNotification('Item added to basket!', 'success');
        
        // Close modal after short delay
        setTimeout(() => {
            $('#order-modal').hide();
            
            // Reset button for next time
            addButton.css('background-color', '')
                     .text('Add to Basket')
                     .prop('disabled', false);
        }, 1500);
    }

    /**
     * Remove item from basket
     */
    function removeFromBasket(e) {
        e.preventDefault();
        const itemId = $(this).data('item-id');
        basket = basket.filter(item => item.id !== itemId);
        saveBasketToStorage();
        updateBasketDisplay();
        showNotification('Item removed from basket', 'info');
    }

    /**
     * Clear entire basket
     */
    function clearBasket() {
        if (confirm('Are you sure you want to clear your basket?')) {
            basket = [];
            saveBasketToStorage();
            updateBasketDisplay();
            showNotification('Basket cleared', 'info');
        }
    }

    /**
     * Update basket display
     */
    function updateBasketDisplay() {
        const basketCount = basket.length;
        const basketBtn = $('#view-basket');
        const basketCountEl = $('#basket-count');
        
        if (basketCount > 0) {
            basketBtn.show();
            basketCountEl.text(basketCount);
        } else {
            basketBtn.hide();
            $('#basket-summary').hide();
        }
        
        // Update basket items
        const basketItems = $('#basket-items');
        basketItems.empty();
        
        if (basketCount === 0) {
            basketItems.html('<p class="empty-basket">Your basket is empty</p>');
        } else {
            basket.forEach(item => {
                const printTypeLabel = getPrintTypeLabel(item.printType);
                const sizeLabel = item.printType === 'digital' ? '' : ` - ${item.printSize}`;
                
                const itemHtml = `
                    <div class="basket-item">
                        <img src="${item.imageUrl}" alt="${item.title}">
                        <div class="item-details">
                            <h4>${item.title}</h4>
                            <p>ID: ${item.uniqueName}</p>
                            <p>${printTypeLabel}${sizeLabel}</p>
                            <p class="item-price">${currencySymbol}${item.price.toFixed(2)}</p>
                        </div>
                        <button class="remove-item" data-item-id="${item.id}">×</button>
                    </div>
                `;
                basketItems.append(itemHtml);
            });
        }
        
        // Update totals
        updateBasketTotals();
    }

    /**
     * Update basket totals
     */
    function updateBasketTotals() {
        const subtotal = basket.reduce((sum, item) => sum + item.price, 0);
        const needsPostage = basket.some(item => item.printType !== 'digital');
        
        console.log('Basket totals debug:', { 
            subtotal: subtotal, 
            basketCount: basket.length,
            freeDeliveryThreshold: freeDeliveryThreshold,
            postageRate: postageRate,
            needsPostage: needsPostage
        });
        
        // Calculate postage - force to number and add default fallback
        let postage = 0;
        if (needsPostage) {
            const postageValue = parseFloat(postageRate) || 10; // Default £10 if undefined
            const thresholdValue = parseFloat(freeDeliveryThreshold) || 0;
            
            // Only apply free delivery if threshold > 0 AND subtotal meets it
            if (thresholdValue > 0 && subtotal >= thresholdValue) {
                postage = 0; // Free delivery earned
            } else {
                postage = postageValue; // Apply postage
            }
        }
        
        const total = subtotal + postage;
        
        console.log('Final totals:', { subtotal: subtotal, postage: postage, total: total });
        
        // Ensure we have valid numbers
        const displaySubtotal = isNaN(subtotal) ? 0 : subtotal;
        const displayPostage = isNaN(postage) ? 0 : postage;
        const displayTotal = isNaN(total) ? 0 : total;
        
        // Update display elements
        $('#subtotal-amount').text(displaySubtotal.toFixed(2));
        $('#postage-amount').text(displayPostage.toFixed(2));
        $('#total-amount').text(displayTotal.toFixed(2));
        
        console.log('Elements updated:', {
            subtotalEl: $('#subtotal-amount').text(),
            postageEl: $('#postage-amount').text(),
            totalEl: $('#total-amount').text()
        });
        
        // Update checkout totals
        $('#checkout-subtotal').text(displaySubtotal.toFixed(2));
        $('#checkout-postage').text(displayPostage.toFixed(2));
        $('#checkout-total').text(displayTotal.toFixed(2));
        
        // Show free delivery message if applicable
        if (needsPostage && freeDeliveryThreshold > 0) {
            const remaining = freeDeliveryThreshold - subtotal;
            if (remaining > 0) {
                const freeDeliveryMsg = `Add ${currencySymbol}${remaining.toFixed(2)} more for free delivery!`;
                $('.free-delivery-notice').remove();
                $('.checkout-totals').prepend(`<div class="free-delivery-notice">${freeDeliveryMsg}</div>`);
            } else {
                $('.free-delivery-notice').remove();
                if (postage === 0) {
                    $('.checkout-totals').prepend('<div class="free-delivery-notice" style="color: green;">🎉 You qualify for free delivery!</div>');
                }
            }
        }
    }

    /**
     * Get print type label
     */
    function getPrintTypeLabel(printType) {
        switch (printType) {
            case 'digital':
                return 'Digital Download';
            case 'print-unframed':
                return 'Print (Unframed)';
            case 'print-framed':
                return 'Print (Framed)';
            default:
                return 'Unknown';
        }
    }

    /**
     * Show basket
     */
    function showBasket() {
        $('#basket-summary').fadeIn(300);
    }

    /**
     * Hide basket
     */
    function hideBasket() {
        $('#basket-summary').fadeOut(300);
    }

    /**
     * Show checkout
     */
    function showCheckout() {
        if (basket.length === 0) {
            showNotification('Your basket is empty', 'error');
            return;
        }
        
        // Populate checkout items
        const checkoutItems = $('#checkout-items');
        checkoutItems.empty();
        
        basket.forEach(item => {
            const printTypeLabel = getPrintTypeLabel(item.printType);
            const sizeLabel = item.printType === 'digital' ? '' : ` - ${item.printSize}`;
            
            const itemHtml = `
                <div class="checkout-item">
                    <span class="item-name">${item.title} (${item.uniqueName})</span>
                    <span class="item-type">${printTypeLabel}${sizeLabel}</span>
                    <span class="item-price">${currencySymbol}${item.price.toFixed(2)}</span>
                </div>
            `;
            checkoutItems.append(itemHtml);
        });
        
        // Show/hide address section based on if physical prints are needed
        const needsAddress = basket.some(item => item.printType !== 'digital');
        const addressSection = $('#address-section');
        const addressInputs = addressSection.find('input[required]');
        
        if (needsAddress) {
            addressSection.show();
            addressInputs.prop('required', true);
        } else {
            addressSection.hide();
            addressInputs.prop('required', false);
        }
        
        updateBasketTotals();
        $('#basket-summary').fadeOut(300);
        $('#checkout-modal').fadeIn(300);
    }

    /**
     * Handle checkout form submission
     */
    function handleCheckout(e) {
        e.preventDefault();
        
        // Check if Stripe is being used - if so, let the Stripe handler deal with it
        const paymentMethodInput = document.getElementById('payment-method');
        if (paymentMethodInput && paymentMethodInput.value === 'stripe') {
            console.log('Stripe payment detected - skipping store.js handler');
            return; // Let the Stripe handler in page-store.php take over
        }
        
        if (basket.length === 0) {
            showNotification('Your basket is empty', 'error');
            return;
        }
        
        const formData = new FormData(e.target);
        const orderData = {
            customer: {
                name: formData.get('customer-name'),
                email: formData.get('customer-email'),
                phone: formData.get('customer-phone'),
                address: {
                    line1: formData.get('address-line1'),
                    line2: formData.get('address-line2'),
                    city: formData.get('address-city'),
                    postcode: formData.get('address-postcode'),
                    country: formData.get('address-country')
                }
            },
            items: basket,
            totals: {
                subtotal: parseFloat($('#checkout-subtotal').text()),
                postage: parseFloat($('#checkout-postage').text()),
                total: parseFloat($('#checkout-total').text())
            },
            specialInstructions: formData.get('special-instructions')
        };
        
        // Show processing state
        $('#submit-order').prop('disabled', true).text('Processing...');
        
        // Submit order via AJAX
        $.ajax({
            url: storePricing.ajaxUrl,
            type: 'POST',
            data: {
                action: 'submit_photo_order',
                nonce: storePricing.nonce,
                order_data: JSON.stringify(orderData)
            },
            success: function(response) {
                if (response.success) {
                    const orderId = response.data.order_id;
                    showNotification('Order submitted successfully! Order ID: ' + orderId + '. You will receive a confirmation email shortly.', 'success');
                    
                    // Clear basket
                    basket = [];
                    saveBasketToStorage();
                    updateBasketDisplay();
                    
                    // Close modal
                    closeModals();
                    
                    // Reset form
                    $('#checkout-form')[0].reset();
                } else {
                    showNotification('Error submitting order: ' + (response.data || 'Unknown error'), 'error');
                }
            },
            error: function() {
                showNotification('Error submitting order. Please try again.', 'error');
            },
            complete: function() {
                $('#submit-order').prop('disabled', false).text('Submit Order');
            }
        });
    }

    /**
     * Close all modals
     */
    function closeModals() {
        $('.image-modal, .order-modal, .checkout-modal').fadeOut(300);
    }

    /**
     * Save basket to localStorage
     */
    function saveBasketToStorage() {
        localStorage.setItem('photoBasket', JSON.stringify(basket));
    }

    /**
     * Load basket from localStorage
     */
    function loadBasketFromStorage() {
        const saved = localStorage.getItem('photoBasket');
        if (saved) {
            try {
                basket = JSON.parse(saved);
            } catch (e) {
                basket = [];
            }
        }
    }

    /**
     * Favorites Management
     */
    function loadFavoritesFromStorage() {
        const stored = localStorage.getItem('photoFavorites');
        favorites = stored ? JSON.parse(stored) : [];
    }
    
    function saveFavoritesToStorage() {
        localStorage.setItem('photoFavorites', JSON.stringify(favorites));
    }
    
    function toggleFavorite(photoId) {
        const index = favorites.indexOf(photoId);
        const isFavorite = index === -1;
        
        if (index > -1) {
            favorites.splice(index, 1);
        } else {
            favorites.push(photoId);
        }
        saveFavoritesToStorage();
        updateFavoritesDisplay();
        
        // Track globally via AJAX
        const ajaxurl = typeof ajaxData !== 'undefined' && ajaxData.ajaxurl ? ajaxData.ajaxurl : '';
        console.log('[FAVORITE] Tracking favorite');
        console.log('[FAVORITE] ajaxData available:', typeof ajaxData !== 'undefined');
        console.log('[FAVORITE] ajaxurl:', ajaxurl);
        console.log('[FAVORITE] photo_id:', photoId);
        console.log('[FAVORITE] is_favorite:', isFavorite);
        
        if (ajaxurl) {
            $.post(ajaxurl, {
                action: 'track_photo_favorite',
                photo_id: photoId,
                is_favorite: isFavorite
            }, function(response) {
                console.log('[FAVORITE] Success response:', response);
                if (response.success && response.data && response.data.count !== undefined) {
                    console.log('[FAVORITE] New count:', response.data.count);
                    
                    // Update the badge display in real-time
                    const photoItem = $('.photo-item[data-unique-name="' + photoId + '"]');
                    const existingBadge = photoItem.find('.favorite-count');
                    const newCount = response.data.count;
                    
                    if (newCount > 0) {
                        if (existingBadge.length) {
                            // Update existing badge
                            existingBadge.html('<i class="fas fa-heart"></i> ' + newCount);
                        } else {
                            // Create new badge
                            const badge = $('<div class="favorite-count"><i class="fas fa-heart"></i> ' + newCount + '</div>');
                            photoItem.find('.photo-info').append(badge);
                        }
                    } else {
                        // Remove badge if count is 0
                        existingBadge.remove();
                    }
                }
            }).fail(function(xhr, status, error) {
                console.error('[FAVORITE] AJAX failed:', status, error);
                console.error('[FAVORITE] Response:', xhr.responseText);
            });
        } else {
            console.error('[FAVORITE] ERROR: ajaxurl not defined - cannot track favorite to server');
            console.error('[FAVORITE] ajaxData object:', typeof ajaxData !== 'undefined' ? ajaxData : 'undefined');
        }
    }
    
    function updateFavoritesDisplay() {
        const favCount = favorites.length;
        const $favCountSpan = $('#favorites-count');
        
        // Show/hide count based on whether there are favorites
        if (favCount > 0) {
            $favCountSpan.text(`(${favCount})`).show();
        } else {
            $favCountSpan.hide();
        }
        
        $('.favorite-btn').each(function() {
            const photoId = $(this).data('photo-id');
            const isFavorite = favorites.includes(photoId);
            const icon = $(this).find('i');
            
            if (isFavorite) {
                icon.removeClass('far').addClass('fas');
                $(this).addClass('is-favorite').attr('title', 'Remove from favorites');
            } else {
                icon.removeClass('fas').addClass('far');
                $(this).removeClass('is-favorite').attr('title', 'Add to favorites');
            }
        });
        
        // Update modal favorite button
        updateModalFavoriteButton();
        
        if (showingFavoritesOnly) {
            filterFavorites();
        }
    }
    
    /**
     * Update modal favorite button state
     */
    function updateModalFavoriteButton() {
        if (modalPhotoData && modalPhotoData.uniqueName) {
            const isFavorite = favorites.includes(modalPhotoData.uniqueName);
            const $modalBtn = $('#modal-favorite-btn');
            const icon = $modalBtn.find('i');
            
            if (isFavorite) {
                icon.removeClass('far').addClass('fas');
                $modalBtn.addClass('is-favorite').attr('title', 'Remove from favorites');
            } else {
                icon.removeClass('fas').addClass('far');
                $modalBtn.removeClass('is-favorite').attr('title', 'Add to favorites');
            }
        }
    }
    
    function filterFavorites() {
        $('.photo-item').each(function() {
            const photoId = $(this).data('unique-name');
            if (favorites.includes(photoId)) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
        
        allPhotos = $('.photo-item:visible').toArray();
        currentPage = 1;
        updatePagination();
        
        if (favorites.length === 0) {
            if ($('.no-favorites-message').length === 0) {
                $('.store-gallery').append(
                    '<div class="no-favorites-message" style="text-align: center; padding: 60px 20px; color: #999;">' +
                    '<i class="far fa-heart" style="font-size: 64px; margin-bottom: 20px; display: block;"></i>' +
                    '<p style="font-size: 18px;">No favorites yet!</p>' +
                    '<p>Click the heart icon on photos to add them to your favorites.</p>' +
                    '</div>'
                );
            }
        } else {
            $('.no-favorites-message').remove();
        }
    }
    
    function showAllPhotos() {
        showingFavoritesOnly = false;
        $('.photo-item').show();
        $('.no-favorites-message').remove();
        allPhotos = $('.photo-item').toArray();
        currentPage = 1;
        updatePagination();
    }

    /**
     * Show notification message
     */
    function showNotification(message, type = 'info') {
        // Remove existing notifications
        $('.store-notification').remove();
        
        const notification = $(`
            <div class="store-notification ${type}" style="position: fixed; top: 20px; right: 20px; z-index: 10000; background: ${type === 'success' ? '#28a745' : type === 'error' ? '#dc3545' : '#007cba'}; color: white; padding: 15px 20px; border-radius: 5px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); font-weight: 500; max-width: 300px;">
                ${message}
                <button class="notification-close" style="background: none; border: none; color: white; float: right; font-size: 18px; margin-left: 10px; cursor: pointer; padding: 0;">×</button>
            </div>
        `);
        
        $('body').append(notification);
        
        // Slide in animation
        notification.css({
            transform: 'translateX(100%)',
            transition: 'transform 0.3s ease'
        });
        
        setTimeout(() => {
            notification.css('transform', 'translateX(0)');
        }, 10);
        
        // Auto-hide after 3 seconds
        setTimeout(() => {
            notification.css('transform', 'translateX(100%)');
            setTimeout(() => notification.remove(), 300);
        }, 3000);
        
        // Manual close
        notification.find('.notification-close').on('click', () => {
            notification.css('transform', 'translateX(100%)');
            setTimeout(() => notification.remove(), 300);
        });
    }

    // Initialize when document is ready
    $(document).ready(function() {
        if ($('.store-page').length > 0) {
            initStore();
            
            // Favorite button click handler (click and touch for mobile)
            $(document).on('click touchend', '.favorite-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                const photoId = $(this).data('photo-id');
                toggleFavorite(photoId);
                return false;
            });
            
            // Modal favorite button
            $('#modal-favorite-btn').on('click touchend', function(e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                if (modalPhotoData && modalPhotoData.uniqueName) {
                    toggleFavorite(modalPhotoData.uniqueName);
                }
                return false;
            });
            
            // Filter button handlers
            $('#show-all-photos').on('click', function() {
                $('.filter-btn').removeClass('active');
                $(this).addClass('active');
                showAllPhotos();
            });
            
            $('#show-favorites').on('click', function() {
                showingFavoritesOnly = true;
                $('.filter-btn').removeClass('active');
                $(this).addClass('active');
                filterFavorites();
            });
            
            $('#show-most-favorited').on('click', function() {
                $('.filter-btn').removeClass('active');
                $(this).addClass('active');
                showMostFavorited();
            });
        }
    });
    
    /**
     * Show most favorited photos by all visitors
     */
    function showMostFavorited() {
        const ajaxurl = typeof ajaxData !== 'undefined' ? ajaxData.ajaxurl : (typeof window.ajaxurl !== 'undefined' ? window.ajaxurl : '');
        if (!ajaxurl) return;
        
        $.post(ajaxurl, {
            action: 'get_most_favorited'
        }, function(response) {
            if (response.success && response.data.length > 0) {
                // Hide all photos first
                $('.photo-item').hide();
                $('.no-favorites-message').remove();
                
                // Server returns photos sorted by favorite_count DESC
                // Display them in that exact order
                const container = $('.store-gallery');
                
                response.data.forEach(item => {
                    const photoEl = $('.photo-item[data-unique-name="' + item.photo_id + '"]');
                    if (photoEl.length) {
                        // Move to end of container to maintain order
                        container.append(photoEl[0]);
                        photoEl.show();
                    }
                });
                
                allPhotos = $('.photo-item:visible').toArray();
                currentPage = 1;
                updatePagination();
            } else {
                $('.photo-item').hide();
                if ($('.no-favorites-message').length === 0) {
                    $('.store-gallery').append(
                        '<div class="no-favorites-message" style="text-align: center; padding: 60px 20px; color: #999;">' +
                        '<i class="fas fa-fire" style="font-size: 64px; margin-bottom: 20px; display: block; color: #ff6b6b;"></i>' +
                        '<p style="font-size: 18px;">No photos have been favorited yet!</p>' +
                        '<p>Be the first to favorite photos and help create the Top 10.</p>' +
                        '</div>'
                    );
                }
            }
        });
    }
    
    // Expose functions globally for Stripe payment success modal
    window.storeUpdateBasketDisplay = updateBasketDisplay;
    window.storeBasket = basket;

})(jQuery);
