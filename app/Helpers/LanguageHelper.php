<?php

namespace App\Helpers;

use App\Services\LanguageService;

class LanguageHelper
{
    /**
     * Get current language
     */
    /**
     * Translate a free-text label coming from data (role name, category name, array label) through the
     * JSON translations. Returns the original text when there is no translation or when the text happens
     * to match a translation group name (e.g. "facility"), so it can never output an array.
     */
    public static function label($text): string
    {
        $text = (string) $text;
        if ($text === '') {
            return '';
        }
        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }

    public static function getCurrentLanguage()
    {
        return app(LanguageService::class)->getCurrentLanguage();
    }

    /**
     * Check if current language is RTL
     */
    public static function isRTL()
    {
        return app(LanguageService::class)->isRTL();
    }

    /**
     * Get current language data
     */
    public static function getCurrentLanguageData()
    {
        return app(LanguageService::class)->getCurrentLanguageData();
    }

    /**
     * Get available languages
     */
    public static function getAvailableLanguages()
    {
        return app(LanguageService::class)->getAvailableLanguages();
    }

    /**
     * Get language switcher data
     */
    public static function getLanguageSwitcherData()
    {
        return app(LanguageService::class)->getLanguageSwitcherData();
    }

    /**
     * Get localized route
     */
    public static function getLocalizedRoute($name, $parameters = [], $absolute = true)
    {
        return app(LanguageService::class)->getLocalizedRoute($name, $parameters, $absolute);
    }

    /**
     * Get localized URL
     */
    public static function getLocalizedUrl($path = '', $parameters = [], $secure = null)
    {
        return app(LanguageService::class)->getLocalizedUrl($path, $parameters, $secure);
    }

    /**
     * Get translation with fallback
     */
    public static function trans($key, $replace = [], $locale = null)
    {
        return app(LanguageService::class)->trans($key, $replace, $locale);
    }

    /**
     * Get choice translation with fallback
     */
    public static function transChoice($key, $number, $replace = [], $locale = null)
    {
        return app(LanguageService::class)->transChoice($key, $number, $replace, $locale);
    }

    /**
     * Get direction attribute for HTML
     */
    public static function getDirection()
    {
        return self::isRTL() ? 'rtl' : 'ltr';
    }

    /**
     * Get text alignment class
     */
    public static function getTextAlign()
    {
        return self::isRTL() ? 'text-right' : 'text-left';
    }

    /**
     * Get float class
     */
    public static function getFloat($side = 'left')
    {
        if (self::isRTL()) {
            return $side === 'left' ? 'float-right' : 'float-left';
        }
        return $side === 'left' ? 'float-left' : 'float-right';
    }

    /**
     * Get margin class
     */
    public static function getMargin($side = 'left')
    {
        if (self::isRTL()) {
            return $side === 'left' ? 'me-auto' : 'ms-auto';
        }
        return $side === 'left' ? 'ms-auto' : 'me-auto';
    }

    /**
     * Get padding class
     */
    public static function getPadding($side = 'left')
    {
        if (self::isRTL()) {
            return $side === 'left' ? 'pe-3' : 'ps-3';
        }
        return $side === 'left' ? 'ps-3' : 'pe-3';
    }

    /**
     * Get border class
     */
    public static function getBorder($side = 'left')
    {
        if (self::isRTL()) {
            return $side === 'left' ? 'border-end' : 'border-start';
        }
        return $side === 'left' ? 'border-start' : 'border-end';
    }

    /**
     * Get position class
     */
    public static function getPosition($side = 'left')
    {
        if (self::isRTL()) {
            return $side === 'left' ? 'right-0' : 'left-0';
        }
        return $side === 'left' ? 'left-0' : 'right-0';
    }

    /**
     * Get transform class
     */
    public static function getTransform($direction = 'left')
    {
        if (self::isRTL()) {
            return $direction === 'left' ? 'translate-x-100' : '-translate-x-100';
        }
        return $direction === 'left' ? '-translate-x-100' : 'translate-x-100';
    }

    /**
     * Get flex direction class
     */
    public static function getFlexDirection()
    {
        return self::isRTL() ? 'flex-row-reverse' : 'flex-row';
    }

    /**
     * Get justify content class
     */
    public static function getJustifyContent($side = 'start')
    {
        if (self::isRTL()) {
            return $side === 'start' ? 'justify-content-end' : 'justify-content-start';
        }
        return $side === 'start' ? 'justify-content-start' : 'justify-content-end';
    }

    /**
     * Get align items class
     */
    public static function getAlignItems($side = 'start')
    {
        if (self::isRTL()) {
            return $side === 'start' ? 'align-items-end' : 'align-items-start';
        }
        return $side === 'start' ? 'align-items-start' : 'align-items-end';
    }

    /**
     * Get order class
     */
    public static function getOrder($position = 'first')
    {
        if (self::isRTL()) {
            return $position === 'first' ? 'order-last' : 'order-first';
        }
        return $position === 'first' ? 'order-first' : 'order-last';
    }

    /**
     * Get language name by code
     */
    public static function getLanguageName($code)
    {
        $languages = self::getAvailableLanguages();
        return $languages[$code]['name'] ?? $code;
    }

    /**
     * Get native language name by code
     */
    public static function getNativeLanguageName($code)
    {
        $languages = self::getAvailableLanguages();
        return $languages[$code]['native'] ?? $code;
    }

    /**
     * Get language flag by code
     */
    public static function getLanguageFlag($code)
    {
        $languages = self::getAvailableLanguages();
        return $languages[$code]['flag'] ?? '🌐';
    }

    /**
     * Check if language is RTL by code
     */
    public static function isLanguageRTL($code)
    {
        $languages = self::getAvailableLanguages();
        return $languages[$code]['rtl'] ?? false;
    }

    /**
     * Get localized city name
     */
    public static function getCityName($city, $locale = null)
    {
        if (!$city) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Get translation for the requested locale
        $translation = $city->translation($locale);
        return $translation ? $translation->name : '';
    }

    /**
     * Get localized city description
     */
    public static function getCityDescription($city, $locale = null)
    {
        if (!$city) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Get translation for the requested locale
        $translation = $city->translation($locale);
        return $translation ? $translation->description : '';
    }

    /**
     * Get localized category name
     */
    public static function getCategoryName($category, $locale = null)
    {
        if (!$category) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Use the Category model's translation method
        return $category->getTranslatedName($locale);
    }

    /**
     * Get localized category description
     */
    public static function getCategoryDescription($category, $locale = null)
    {
        if (!$category) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Use the Category model's translation method
        return $category->getTranslatedDescription($locale);
    }

    /**
     * Get localized feature name
     */
    public static function getFeatureName($feature, $locale = null)
    {
        if (!$feature) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Use the Feature model's translation method
        return $feature->getTranslatedName($locale);
    }

    /**
     * Get localized feature description
     */
    public static function getFeatureDescription($feature, $locale = null)
    {
        if (!$feature) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Use the Feature model's translation method
        return $feature->getTranslatedDescription($locale);
    }

    /**
     * Get localized permission name
     */
    public static function getPermissionName($permission, $locale = null)
    {
        if (!$permission) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Use the Permission model's translation method
        return $permission->getTranslatedName($locale);
    }

    /**
     * Get localized permission display name
     */
    public static function getPermissionDisplayName($permission, $locale = null)
    {
        if (!$permission) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Use the Permission model's translation method
        return $permission->getTranslatedDisplayName($locale);
    }

    /**
     * Get localized permission description
     */
    public static function getPermissionDescription($permission, $locale = null)
    {
        if (!$permission) {
            return '';
        }
        
        $locale = $locale ?: app()->getLocale();
        
        // Use the Permission model's translation method
        return $permission->getTranslatedDescription($locale);
    }

    /**
     * Get Saudi Riyal symbol HTML
     */
    public static function getSaudiRiyalSymbol($class = '', $width = '16', $height = '16')
    {
        $svgPath = asset('Saudi_Riyal_Symbol.svg');
        return '<img src="' . $svgPath . '" alt="SAR" class="' . $class . '" width="' . $width . '" height="' . $height . '" style="display: inline-block; vertical-align: middle;">';
    }

    /**
     * Get language switcher HTML
     */
    public static function getLanguageSwitcherHTML($class = '', $showFlags = true, $showNames = true, $dropdown = true)
    {
        $switcher = self::getLanguageSwitcherData();
        $current = self::getCurrentLanguageData();
        
        if ($dropdown) {
            $html = '<div class="language-switcher dropdown ' . $class . '">';
            $html .= '<button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">';
            if ($showFlags) {
                $html .= '<span class="flag">' . $current['flag'] . '</span>';
            }
            if ($showNames) {
                $html .= '<span class="language-name">' . $current['native'] . '</span>';
            }
            $html .= '</button>';
            $html .= '<ul class="dropdown-menu">';
            
            foreach ($switcher as $language) {
                $active = $language['current'] ? ' active' : '';
                $html .= '<li><a class="dropdown-item' . $active . '" href="' . $language['url'] . '" data-language="' . $language['code'] . '">';
                if ($showFlags) {
                    $html .= '<span class="flag me-2">' . $language['flag'] . '</span>';
                }
                if ($showNames) {
                    $html .= '<span class="language-name">' . $language['native'] . '</span>';
                }
                $html .= '</a></li>';
            }
            
            $html .= '</ul></div>';
        } else {
            $html = '<div class="language-switcher-inline ' . $class . '">';
            
            foreach ($switcher as $language) {
                $active = $language['current'] ? ' active' : '';
                $html .= '<a href="' . $language['url'] . '" class="language-link' . $active . '" data-language="' . $language['code'] . '">';
                if ($showFlags) {
                    $html .= '<span class="flag">' . $language['flag'] . '</span>';
                }
                if ($showNames) {
                    $html .= '<span class="language-name">' . $language['native'] . '</span>';
                }
                $html .= '</a>';
            }
            
            $html .= '</div>';
        }
        
        return $html;
    }
}
