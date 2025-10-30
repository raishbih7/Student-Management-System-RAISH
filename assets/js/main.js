// Main JavaScript file for the Student Management System

// Document ready function
$(document).ready(function() {
    
    // Initialize tooltips
    initializeTooltips();
    
    // Initialize flash message auto hide
    initializeFlashMessages();
    
    // Initialize dynamic form validation
    initializeFormValidation();
    
    // Initialize AJAX search functionality
    initializeSearchFunctionality();
    
    // Initialize mobile navigation toggle
    initializeMobileNav();
});

// Initialize tooltips
function initializeTooltips() {
    $('[data-toggle="tooltip"]').hover(function() {
        var tooltip = $(this).attr('data-title');
        $(this).append('<div class="tooltip">' + tooltip + '</div>');
    }, function() {
        $('.tooltip').remove();
    });
}

// Flash message auto hide
function initializeFlashMessages() {
    setTimeout(function() {
        $('.alert').fadeOut('slow');
    }, 3000);
}

// Form validation
function initializeFormValidation() {
    $('form').on('submit', function() {
        var isValid = true;
        
        $(this).find('.required').each(function() {
            if ($(this).val() === '') {
                $(this).addClass('error');
                isValid = false;
                
                if (!$(this).next('.error-message').length) {
                    $(this).after('<div class="error-message">This field is required.</div>');
                }
            } else {
                $(this).removeClass('error');
                $(this).next('.error-message').remove();
            }
        });
        
        // Email validation
        $(this).find('input[type="email"]').each(function() {
            var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if ($(this).val() !== '' && !emailRegex.test($(this).val())) {
                $(this).addClass('error');
                isValid = false;
                
                if (!$(this).next('.error-message').length) {
                    $(this).after('<div class="error-message">Please enter a valid email address.</div>');
                }
            }
        });
        
        return isValid;
    });
    
    // Real-time validation
    $('.required').on('blur', function() {
        if ($(this).val() === '') {
            $(this).addClass('error');
            
            if (!$(this).next('.error-message').length) {
                $(this).after('<div class="error-message">This field is required.</div>');
            }
        } else {
            $(this).removeClass('error');
            $(this).next('.error-message').remove();
        }
    });
    
    // Email validation on blur
    $('input[type="email"]').on('blur', function() {
        var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if ($(this).val() !== '' && !emailRegex.test($(this).val())) {
            $(this).addClass('error');
            
            if (!$(this).next('.error-message').length) {
                $(this).after('<div class="error-message">Please enter a valid email address.</div>');
            }
        } else if ($(this).val() !== '') {
            $(this).removeClass('error');
            $(this).next('.error-message').remove();
        }
    });
}

// AJAX search functionality
function initializeSearchFunctionality() {
    $('#search-input').on('keyup', function() {
        var searchText = $(this).val();
        var searchType = $('#search-type').val();
        
        if (searchText.length > 2) {
            $.ajax({
                url: SITE_URL + '/ajax-search.php',
                method: 'POST',
                data: { 
                    search: searchText,
                    type: searchType
                },
                success: function(response) {
                    $('#search-results').html(response);
                }
            });
        } else {
            $('#search-results').html('');
        }
    });
}

// Mobile navigation toggle
function initializeMobileNav() {
    $('.mobile-menu-toggle').on('click', function() {
        $('nav ul').toggleClass('show');
    });
}

// Confirm delete action
function confirmDelete(message) {
    return confirm(message || 'Are you sure you want to delete this item? This action cannot be undone.');
}

// Format date to display in a user-friendly format
function formatDate(dateString) {
    const options = { year: 'numeric', month: 'long', day: 'numeric' };
    return new Date(dateString).toLocaleDateString(undefined, options);
}

// Calculate age from date of birth
function calculateAge(dob) {
    const birthDate = new Date(dob);
    const today = new Date();
    
    let age = today.getFullYear() - birthDate.getFullYear();
    const monthDiff = today.getMonth() - birthDate.getMonth();
    
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
        age--;
    }
    
    return age;
}

// Function to handle AJAX form submissions
function submitFormAjax(formId, successCallback) {
    $(formId).on('submit', function(e) {
        e.preventDefault();
        
        $.ajax({
            url: $(this).attr('action'),
            type: $(this).attr('method'),
            data: $(this).serialize(),
            success: function(response) {
                if (typeof successCallback === 'function') {
                    successCallback(response);
                }
            },
            error: function(xhr, status, error) {
                alert('An error occurred: ' + error);
            }
        });
    });
} 