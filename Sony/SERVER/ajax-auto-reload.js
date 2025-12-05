class AjaxAutoReload {
    constructor() {
        this.intervals = new Map();
        this.defaultConfig = {
            interval: 30000,
            showLoading: true,
            loadingClass: 'reloading',
            errorClass: 'reload-error',
            successClass: 'reload-success',
            cacheBuster: true,
            onBeforeReload: null,
            onAfterReload: null,
            onError: null,
            preserveScroll: true
        };
        
        this.init();
    }

    // ... (rest of the class remains the same until the reloadContent method) ...

    async reloadContent(id) {
        const instance = this.intervals.get(id);
        if (!instance) return;
        
        const { element, config } = instance;
        
        // Call before reload callback
        if (config.onBeforeReload) {
            config.onBeforeReload(element);
        }
        
        // Store scroll position
        if (config.preserveScroll) {
            element.setAttribute('data-scroll-top', element.scrollTop);
            element.setAttribute('data-scroll-left', element.scrollLeft);
        }
        
        // Show loading state and spinner
        if (config.showLoading) {
            element.classList.add(config.loadingClass);
            this.showSpinner(element); // New method call to display the spinner
        }
        
        try {
            // ... (rest of the try block, including the fetch operation, is unchanged) ...
            
            const html = await response.text();
            const newContent = this.extractContent(html, element);
            
            if (newContent) {
                element.innerHTML = newContent;
                
                // Restore scroll position
                if (config.preserveScroll) {
                    const scrollTop = parseInt(element.getAttribute('data-scroll-top') || '0');
                    const scrollLeft = parseInt(element.getAttribute('data-scroll-left') || '0');
                    element.scrollTop = scrollTop;
                    element.scrollLeft = scrollLeft;
                }
                
                element.classList.remove(config.loadingClass, config.errorClass);
                element.classList.add(config.successClass);
                setTimeout(() => {
                    element.classList.remove(config.successClass);
                }, 1000);
                
                instance.lastReload = Date.now();
                
                if (config.onAfterReload) {
                    config.onAfterReload(element);
                }
                
                console.log(`Content reloaded for instance ${id}`);
            }
            
        } catch (error) {
            console.error(`Auto-reload error for instance ${id}:`, error);
            
            element.classList.remove(config.loadingClass, config.successClass);
            element.classList.add(config.errorClass);
            
            if (config.onError) {
                config.onError(element, error);
            }
        } finally {
            // Remove loading state and hide the spinner
            if (config.showLoading) {
                element.classList.remove(config.loadingClass);
                this.hideSpinner(element); // New method call to hide the spinner
            }
        }
    }

    // New methods for spinner management

    /**
     * Creates and shows a professional spinner within the target element.
     * @param {HTMLElement} element The element to show the spinner in.
     */
    showSpinner(element) {
        // Create the spinner element
        const spinner = document.createElement('div');
        spinner.className = 'ajax-spinner';
        spinner.style.cssText = `
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 1000;
        `;
        
        // Create the actual spinner visual
        spinner.innerHTML = `
            <div class="spinner-border" role="status">
                <span class="sr-only">Loading...</span>
            </div>
        `;

        // Check if an existing spinner is present and remove it before adding the new one
        const existingSpinner = element.querySelector('.ajax-spinner');
        if (existingSpinner) {
            existingSpinner.remove();
        }

        element.appendChild(spinner);
    }

    /**
     * Hides and removes the spinner from the element.
     * @param {HTMLElement} element The element to remove the spinner from.
     */
    hideSpinner(element) {
        const spinner = element.querySelector('.ajax-spinner');
        if (spinner) {
            spinner.remove();
        }
    }

    // ... (rest of the class, including the public API methods, remains the same) ...
}

// Add CSS for the spinner
const autoReloadStyles = document.createElement('style');
autoReloadStyles.textContent = `
    .auto-reload {
        position: relative;
    }
    .auto-reload.reloading {
        opacity: 0.7;
    }
    .ajax-spinner {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        z-index: 1000;
    }
    
    /* Professional Spinner CSS (Example: Bootstrap-like spinner) */
    .spinner-border {
      display: inline-block;
      width: 2rem;
      height: 2rem;
      vertical-align: -0.125em;
      border: 0.25em solid currentColor;
      border-right-color: transparent;
      border-radius: 50%;
      animation: .75s linear infinite spinner-border;
    }
    
    .sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        border: 0;
    }
    
    @keyframes spinner-border {
      to { transform: rotate(360deg); }
    }
    
    .auto-reload.reload-error {
        border: 2px solid #e74c3c !important;
        background-color: rgba(231, 76, 60, 0.1) !important;
    }
    
    .auto-reload.reload-success {
        border: 2px solid #27ae60 !important;
        background-color: rgba(39, 174, 96, 0.1) !important;
        transition: all 0.3s ease;
    }
    
    #auto-reload-controls button {
        background: #3498db;
        color: white;
        border: none;
        border-radius: 4px;
        cursor: pointer;
    }
    
    #auto-reload-controls button:hover {
        background: #2980b9;
    }
    
    #auto-reload-controls button:active {
        transform: translateY(1px);
    }
`;

document.head.appendChild(autoReloadStyles);

// Initialize when DOM is ready
let autoReloadSystem;
document.addEventListener('DOMContentLoaded', () => {
    autoReloadSystem = new AjaxAutoReload();
    window.autoReload = autoReloadSystem;
    console.log('AJAX Auto-Reload System initialized');
});

// Export for module systems
if (typeof module !== 'undefined' && module.exports) {
    module.exports = AjaxAutoReload;
}