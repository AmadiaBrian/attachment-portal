/**
 * Auto-reload functionality for dynamic content
 * Include this script in any page that needs auto-refreshing content
 */

const defaultConfig = {
    containerId: 'autoReloadContent',
    url: window.location.href,
    interval: 30000,
    params: {}
};

let refreshInterval;

function initAutoReload(options = {}) {
    const config = { ...defaultConfig, ...options };
    
    if (refreshInterval) clearInterval(refreshInterval);
    
    updateContent(config);
    refreshInterval = setInterval(() => updateContent(config), config.interval);
    
    return function stopAutoReload() {
        if (refreshInterval) {
            clearInterval(refreshInterval);
            refreshInterval = null;
        }
    };
}

async function updateContent(config) {
    const container = document.getElementById(config.containerId);
    if (!container) return;
    
    try {
        const url = new URL(config.url, window.location.origin);
        url.searchParams.append('_', Date.now());
        
        const response = await fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store'
        });
        
        if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
        container.innerHTML = await response.text();
    } catch (error) {
        console.error('Auto-reload error:', error);
    }
}

// Add CSS for loading state
const style = document.createElement('style');
style.textContent = `
    #autoReloadContent.loading {
        opacity: 0.7;
        position: relative;
    }
    #autoReloadContent.loading::after {
        content: '⏳ Loading...';
        position: absolute;
        top: 10px;
        right: 10px;
        font-size: 12px;
        color: #666;
    }
`;
document.head.appendChild(style);
