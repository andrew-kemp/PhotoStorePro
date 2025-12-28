document.addEventListener('DOMContentLoaded', function() {
    // Initialize favorites functionality
    let favorites = [];
    const STORAGE_KEY = 'photoFavorites';
    let updateLightboxFavoriteButton = null; // Will be set by lightbox
    
    function loadFavorites() {
        try {
            const stored = localStorage.getItem(STORAGE_KEY);
            favorites = stored ? JSON.parse(stored) : [];
        } catch (e) {
            console.error('Error loading favorites:', e);
            favorites = [];
        }
        updateFavoriteButtons();
    }
    
    function saveFavorites() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(favorites));
        } catch (e) {
            console.error('Error saving favorites:', e);
        }
    }
    
    function toggleFavorite(photoId) {
        const index = favorites.indexOf(photoId);
        const isFavorite = index === -1;
        
        if (index > -1) {
            favorites.splice(index, 1);
        } else {
            favorites.push(photoId);
        }
        saveFavorites();
        updateFavoriteButtons();
        if (updateLightboxFavoriteButton) {
            updateLightboxFavoriteButton();
        }
        
        // Dispatch custom event for modal favorite button
        document.dispatchEvent(new CustomEvent('favoritesChanged', { detail: { photoId, isFavorite } }));
        
        // Track globally via AJAX
        if (typeof jQuery !== 'undefined' && typeof ajaxData !== 'undefined' && ajaxData.ajaxurl) {
            jQuery.post(ajaxData.ajaxurl, {
                action: 'track_photo_favorite',
                photo_id: photoId,
                is_favorite: isFavorite
            }, function(response) {
                console.log('[GALLERY FAV] AJAX response:', response);
                if (response.success && response.data && response.data.count !== undefined) {
                    console.log('[GALLERY FAV] Updating count for photo:', photoId, 'New count:', response.data.count);
                    
                    // Update the badge display in real-time
                    const galleryItem = jQuery('.gallery-item[data-unique="' + photoId + '"]');
                    console.log('[GALLERY FAV] Found gallery items:', galleryItem.length);
                    
                    const existingBadge = galleryItem.find('.favorite-count');
                    console.log('[GALLERY FAV] Existing badges:', existingBadge.length);
                    
                    const newCount = response.data.count;
                    
                    if (newCount > 0) {
                        if (existingBadge.length) {
                            // Update existing badge
                            console.log('[GALLERY FAV] Updating existing badge');
                            existingBadge.html('<i class="fas fa-heart"></i> ' + newCount);
                        } else {
                            // Create new badge after the h3 title
                            console.log('[GALLERY FAV] Creating new badge');
                            const badge = jQuery('<div class="favorite-count"><i class="fas fa-heart"></i> ' + newCount + '</div>');
                            galleryItem.find('.gallery-item-info h3').after(badge);
                        }
                    } else {
                        // Remove badge if count is 0
                        console.log('[GALLERY FAV] Removing badge');
                        existingBadge.remove();
                    }
                } else {
                    console.error('[GALLERY FAV] Invalid response or no count:', response);
                }
            }).fail(function(xhr, status, error) {
                console.error('[GALLERY FAV] AJAX failed:', status, error);
                console.error('[GALLERY FAV] Response:', xhr.responseText);
            });
        }
    }
    
    function updateFavoriteButtons() {
        const favButtons = document.querySelectorAll('.favorite-btn');
        favButtons.forEach(btn => {
            const photoId = btn.getAttribute('data-photo-id');
            const isFavorite = favorites.includes(photoId);
            const icon = btn.querySelector('i');
            
            if (isFavorite) {
                icon.classList.remove('far');
                icon.classList.add('fas');
                btn.classList.add('is-favorite');
                btn.setAttribute('title', 'Remove from favorites');
            } else {
                icon.classList.remove('fas');
                icon.classList.add('far');
                btn.classList.remove('is-favorite');
                btn.setAttribute('title', 'Add to favorites');
            }
        });
    }
    
    // Handle favorite button clicks (both click and touch for mobile)
    function handleFavoriteClick(e) {
        if (e.target.closest('.favorite-btn')) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            const btn = e.target.closest('.favorite-btn');
            const photoId = btn.getAttribute('data-photo-id');
            if (photoId) {
                toggleFavorite(photoId);
            }
            return false;
        }
    }
    
    document.addEventListener('click', handleFavoriteClick, true);
    document.addEventListener('touchend', handleFavoriteClick, true);
    
    // Load favorites on page load
    loadFavorites();
    
    // Gallery filter buttons (page-galleries)
    try {
        const filterBtns = document.querySelectorAll('.filter-btn');
        const galleryCards = document.querySelectorAll('.gallery-card');

        if (filterBtns.length && galleryCards.length) {
            filterBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    filterBtns.forEach(b => b.classList.remove('active'));
                    this.classList.add('active');

                    const filterValue = (this.dataset.filter || '').toLowerCase();

                    galleryCards.forEach(card => {
                        const cardFilter = (card.dataset.filter || '').toLowerCase();
                        if (filterValue === 'all' || cardFilter === filterValue) {
                            card.style.display = '';
                        } else {
                            card.style.display = 'none';
                        }
                    });
                });
            });
        }
    } catch (e) {
        console.error('Gallery filter init error', e);
    }

    // Simple lightbox for single-gallery pages - DISABLED (using template modal instead)
    // The single-gallery.php template has its own modal implementation
    if (false) {
        const galleryGrid = document.querySelector('.gallery-grid');
        if (!galleryGrid) return;

        const items = Array.from(galleryGrid.querySelectorAll('.gallery-item'));
        if (!items.length) return;

        // Build modal elements
        const modal = document.createElement('div');
        modal.className = 'galleries-lightbox';
        modal.style.display = 'none';
        modal.style.position = 'fixed';
        modal.style.inset = '0';
        modal.style.background = 'rgba(0,0,0,0.9)';
        modal.style.zIndex = '10000';
        modal.style.alignItems = 'center';
        modal.style.justifyContent = 'center';
        modal.style.flexDirection = 'column';

        const img = document.createElement('img');
        img.style.maxWidth = '90%';
        img.style.maxHeight = '90%';
        img.style.boxShadow = '0 20px 60px rgba(0,0,0,0.6)';

        const closeBtn = document.createElement('button');
        closeBtn.textContent = '×';
        closeBtn.style.position = 'absolute';
        closeBtn.style.top = '20px';
        closeBtn.style.right = '20px';
        closeBtn.style.fontSize = '30px';
        closeBtn.style.color = '#fff';
        closeBtn.style.background = 'transparent';
        closeBtn.style.border = 'none';
        closeBtn.style.cursor = 'pointer';
        closeBtn.style.zIndex = '1';
        
        // Create favorite button for lightbox
        const lightboxFavoriteBtn = document.createElement('button');
        lightboxFavoriteBtn.className = 'lightbox-favorite-btn';
        lightboxFavoriteBtn.innerHTML = '<i class="fas fa-heart"></i>';
        lightboxFavoriteBtn.setAttribute('title', 'Add to favorites');
        lightboxFavoriteBtn.style.position = 'absolute';
        lightboxFavoriteBtn.style.bottom = '20px';
        lightboxFavoriteBtn.style.right = '20px';
        lightboxFavoriteBtn.style.background = 'rgba(0, 0, 0, 0.8)';
        lightboxFavoriteBtn.style.border = '2px solid rgba(255, 255, 255, 0.3)';
        lightboxFavoriteBtn.style.outline = 'none';
        lightboxFavoriteBtn.style.borderRadius = '50%';
        lightboxFavoriteBtn.style.width = '60px';
        lightboxFavoriteBtn.style.height = '60px';
        lightboxFavoriteBtn.style.display = 'flex';
        lightboxFavoriteBtn.style.alignItems = 'center';
        lightboxFavoriteBtn.style.justifyContent = 'center';
        lightboxFavoriteBtn.style.cursor = 'pointer';
        lightboxFavoriteBtn.style.zIndex = '1';
        lightboxFavoriteBtn.style.color = 'white';
        lightboxFavoriteBtn.style.fontSize = '26px';
        lightboxFavoriteBtn.style.transition = 'all 0.3s ease';

        modal.appendChild(img);
        modal.appendChild(closeBtn);
        modal.appendChild(lightboxFavoriteBtn);
        document.body.appendChild(modal);

        let currentIndex = 0;
        let currentPhotoId = null;
        
        function updateLightboxFavoriteButton() {
            if (!currentPhotoId) return;
            const isFavorite = favorites.includes(currentPhotoId);
            const icon = lightboxFavoriteBtn.querySelector('i');
            
            if (isFavorite) {
                icon.classList.remove('far');
                icon.classList.add('fas');
                lightboxFavoriteBtn.style.background = '#e74c3c';
                lightboxFavoriteBtn.style.borderColor = '#e74c3c';
                lightboxFavoriteBtn.setAttribute('title', 'Remove from favorites');
            } else {
                icon.classList.remove('fas');
                icon.classList.add('far');
                lightboxFavoriteBtn.style.background = 'rgba(0, 0, 0, 0.8)';
                lightboxFavoriteBtn.style.borderColor = 'rgba(255, 255, 255, 0.3)';
                lightboxFavoriteBtn.setAttribute('title', 'Add to favorites');
            }
        }

        function showModal(index) {
            const item = items[index];
            if (!item) return;
            const imageEl = item.querySelector('img');
            if (!imageEl) return;
            img.src = imageEl.src || imageEl.dataset.src || imageEl.getAttribute('data-full') || '';
            modal.style.display = 'flex';
            lightboxFavoriteBtn.style.display = 'flex'; // Ensure button is visible
            currentIndex = index;
            currentPhotoId = item.getAttribute('data-unique');
            updateLightboxFavoriteButton();
        }

        function hideModal() { 
            modal.style.display = 'none'; 
            lightboxFavoriteBtn.style.display = 'none';
        }

        // click on item
        items.forEach((it, idx) => {
            it.addEventListener('click', function(e) {
                // prevent clicks on links inside actions
                const link = e.target.closest('a');
                if (link) return;
                
                // prevent clicks on favorite button from opening lightbox
                const favoriteBtn = e.target.closest('.favorite-btn');
                if (favoriteBtn) {
                    e.stopPropagation();
                    return;
                }
                
                showModal(idx);
            });
            
            // Also handle view button specifically
            const viewBtn = it.querySelector('.view-image-btn');
            if (viewBtn) {
                viewBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    showModal(idx);
                });
            }
        });

        closeBtn.addEventListener('click', hideModal);
        
        lightboxFavoriteBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            if (currentPhotoId) {
                toggleFavorite(currentPhotoId);
            }
        });
        
        modal.addEventListener('click', function(e) {
            if (e.target === modal) hideModal();
        });

        // keyboard navigation
        document.addEventListener('keydown', function(e) {
            if (modal.style.display !== 'flex') return;
            if (e.key === 'Escape') hideModal();
            if (e.key === 'ArrowRight') {
                const newIndex = Math.min(currentIndex + 1, items.length - 1);
                if (newIndex !== currentIndex) showModal(newIndex);
            }
            if (e.key === 'ArrowLeft') {
                const newIndex = Math.max(currentIndex - 1, 0);
                if (newIndex !== currentIndex) showModal(newIndex);
            }
        });
    } catch (e) {
        console.error('Gallery lightbox init error', e);
    }
});
