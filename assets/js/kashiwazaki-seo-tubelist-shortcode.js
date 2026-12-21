( function() {
    'use strict';

    // NV4: 動きを抑える設定なら smooth scroll を無効化
    function prefersReducedMotion() {
        return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
    }

    function scrollBehavior() {
        return prefersReducedMotion() ? 'auto' : 'smooth';
    }

    function showItems( container, predicate ) {
        var items = container.querySelectorAll( '.kstls-item' );
        for ( var i = 0; i < items.length; i++ ) {
            var item = items[ i ];
            if ( predicate( item, i ) ) {
                item.removeAttribute( 'hidden' );
            } else {
                item.setAttribute( 'hidden', '' );
            }
        }
    }

    function computeScrollOffset( container ) {
        var styles  = window.getComputedStyle( container );
        var raw     = styles.getPropertyValue( '--kstls-scroll-offset' );
        var parsed  = parseInt( raw, 10 );
        return isNaN( parsed ) ? 80 : parsed;
    }

    // 8 ページ以上のとき、表示中のページの前後だけを数字で出すための並び（0 は省略記号）。
    // PHP 側の compute_pagination_pages() と同じ
    function visiblePages( current, total ) {
        var list  = [ 1 ];
        var start = Math.max( 2, current - 1 );
        var end   = Math.min( total - 1, current + 1 );
        if ( start > 2 ) {
            list.push( 0 );
        }
        for ( var p = start; p <= end; p++ ) {
            list.push( p );
        }
        if ( end < total - 1 ) {
            list.push( 0 );
        }
        list.push( total );
        return list;
    }

    // 数字の <li> ならページ番号、省略記号の <li> なら 0
    function pageOfItem( item ) {
        var btn = item.querySelector( '.kstls-page-number' );
        return btn ? parseInt( btn.getAttribute( 'data-page' ), 10 ) : 0;
    }

    function setupPaginate( container ) {
        var perPage = parseInt( container.getAttribute( 'data-per-page' ), 10 ) || 12;
        var total   = parseInt( container.getAttribute( 'data-total' ), 10 ) || 0;
        var pages   = Math.max( 1, Math.ceil( total / perPage ) );
        var nav     = container.querySelector( '.kstls-pagination' );
        if ( ! nav ) {
            return;
        }
        var prevBtn = nav.querySelector( '.kstls-page-prev' );
        var nextBtn = nav.querySelector( '.kstls-page-next' );
        var current = 1;

        var numberList   = nav.querySelector( '.kstls-page-numbers' );
        var ellipsis     = nav.querySelector( '.kstls-page-ellipsis' );
        var ellipsisItem = ellipsis ? ellipsis.parentNode.cloneNode( true ) : null;

        function bindNumber( btn ) {
            btn.addEventListener( 'click', function() {
                goTo( parseInt( btn.getAttribute( 'data-page' ), 10 ) );
            } );
        }

        function createNumberItem( page ) {
            var item  = numberList.firstElementChild.cloneNode( true );
            var btn   = item.querySelector( '.kstls-page-number' );
            var label = btn.getAttribute( 'aria-label' ) || '';
            btn.setAttribute( 'aria-label', label.replace( btn.getAttribute( 'data-page' ), String( page ) ) );
            btn.setAttribute( 'data-page', String( page ) );
            btn.textContent = String( page );
            bindNumber( btn );
            return item;
        }

        // 省略記号があるとき（8 ページ以上）だけ、数字の並びを表示中のページに合わせる。
        // 残る数字は動かさない（押したボタンからフォーカスを外さないため）
        function updateNumbers( page ) {
            if ( ! ellipsisItem ) {
                return;
            }
            var wanted = visiblePages( page, pages );
            var items  = numberList.children;
            for ( var i = items.length - 1; i >= 0; i-- ) {
                var number = pageOfItem( items[ i ] );
                if ( ! number || wanted.indexOf( number ) === -1 ) {
                    numberList.removeChild( items[ i ] );
                }
            }
            var next = numberList.firstElementChild;
            for ( var j = 0; j < wanted.length; j++ ) {
                if ( wanted[ j ] && next && pageOfItem( next ) === wanted[ j ] ) {
                    next = next.nextElementSibling;
                } else {
                    numberList.insertBefore( wanted[ j ] ? createNumberItem( wanted[ j ] ) : ellipsisItem.cloneNode( true ), next );
                }
            }
        }

        function goTo( page ) {
            page    = Math.max( 1, Math.min( pages, page ) );
            current = page;

            showItems( container, function( item ) {
                return parseInt( item.getAttribute( 'data-page' ), 10 ) === page;
            } );

            updateNumbers( page );
            var numberBtns = nav.querySelectorAll( '.kstls-page-number' );
            for ( var i = 0; i < numberBtns.length; i++ ) {
                var btn = numberBtns[ i ];
                var p   = parseInt( btn.getAttribute( 'data-page' ), 10 );
                if ( p === page ) {
                    btn.classList.add( 'is-current' );
                    btn.setAttribute( 'aria-current', 'page' );
                } else {
                    btn.classList.remove( 'is-current' );
                    btn.removeAttribute( 'aria-current' );
                }
            }

            if ( prevBtn ) {
                prevBtn.disabled = ( page <= 1 );
            }
            if ( nextBtn ) {
                nextBtn.disabled = ( page >= pages );
            }

            // U9 + NV11: 上下どちらの方向でも、リスト先頭がヘッダーに隠れない位置にスクロール
            var offset = computeScrollOffset( container );
            var rect   = container.getBoundingClientRect();
            var top    = rect.top + window.pageYOffset - offset;
            if ( top < 0 ) {
                top = 0;
            }
            try {
                window.scrollTo( { top: top, behavior: scrollBehavior() } );
            } catch ( e ) {
                window.scrollTo( 0, top );
            }
        }

        var numberBtns = nav.querySelectorAll( '.kstls-page-number' );
        for ( var i = 0; i < numberBtns.length; i++ ) {
            bindNumber( numberBtns[ i ] );
        }

        if ( prevBtn ) {
            prevBtn.addEventListener( 'click', function() {
                goTo( current - 1 );
            } );
        }
        if ( nextBtn ) {
            nextBtn.addEventListener( 'click', function() {
                goTo( current + 1 );
            } );
        }
    }

    function setupLoadMore( container ) {
        var perPage = parseInt( container.getAttribute( 'data-per-page' ), 10 ) || 12;
        var wrap    = container.querySelector( '.kstls-loadmore' );
        if ( ! wrap ) {
            return;
        }
        var btn = wrap.querySelector( '.kstls-loadmore-button' );
        if ( ! btn ) {
            return;
        }
        var visible = perPage;
        var total   = parseInt( container.getAttribute( 'data-total' ), 10 ) || 0;
        var countEl = btn.querySelector( '.kstls-loadmore-count' );

        btn.addEventListener( 'click', function() {
            visible   = Math.min( total, visible + perPage );
            var items = container.querySelectorAll( '.kstls-item' );
            for ( var i = 0; i < items.length; i++ ) {
                if ( i < visible ) {
                    items[ i ].removeAttribute( 'hidden' );
                }
            }

            var remaining = total - visible;
            if ( remaining <= 0 ) {
                // NV19: ボタンだけでなくラッパー自体を削除して margin の残骸を排除
                if ( wrap.parentNode ) {
                    wrap.parentNode.removeChild( wrap );
                }
            } else if ( countEl ) {
                countEl.textContent = '(' + remaining + ')';
                btn.setAttribute( 'data-remaining', String( remaining ) );
            }
        } );
    }

    function setupCarousel( container ) {
        var prev     = container.querySelector( '.kstls-carousel-prev' );
        var next     = container.querySelector( '.kstls-carousel-next' );
        var viewport = container.querySelector( '.kstls-carousel-viewport' );
        if ( ! prev || ! next || ! viewport ) {
            return;
        }

        function scrollByPage( direction ) {
            var amount = viewport.clientWidth * 0.9 * direction;
            try {
                viewport.scrollBy( { left: amount, behavior: scrollBehavior() } );
            } catch ( e ) {
                viewport.scrollLeft += amount;
            }
        }

        // NV9: scroll 位置を監視して prev/next の disabled を切り替え
        function updateDisabled() {
            var max   = viewport.scrollWidth - viewport.clientWidth;
            var left  = viewport.scrollLeft;
            prev.disabled = left <= 0;
            next.disabled = left >= ( max - 1 );
        }
        updateDisabled();

        prev.addEventListener( 'click', function() { scrollByPage( -1 ); } );
        next.addEventListener( 'click', function() { scrollByPage( 1 ); } );
        viewport.addEventListener( 'scroll', function() {
            window.requestAnimationFrame( updateDisabled );
        } );
        window.addEventListener( 'resize', function() {
            window.requestAnimationFrame( updateDisabled );
        } );

        // NV10: キーボード操作（ArrowLeft / ArrowRight / Home / End）
        viewport.addEventListener( 'keydown', function( e ) {
            switch ( e.key ) {
                case 'ArrowLeft':
                    e.preventDefault();
                    scrollByPage( -1 );
                    break;
                case 'ArrowRight':
                    e.preventDefault();
                    scrollByPage( 1 );
                    break;
                case 'Home':
                    e.preventDefault();
                    try {
                        viewport.scrollTo( { left: 0, behavior: scrollBehavior() } );
                    } catch ( ex ) {
                        viewport.scrollLeft = 0;
                    }
                    break;
                case 'End':
                    e.preventDefault();
                    var max = viewport.scrollWidth - viewport.clientWidth;
                    try {
                        viewport.scrollTo( { left: max, behavior: scrollBehavior() } );
                    } catch ( ex ) {
                        viewport.scrollLeft = max;
                    }
                    break;
                default:
                    return;
            }
        } );
    }

    // B4 fallback: :has() 非対応ブラウザ向けに details open/close で excerpt を JS でも制御
    function setupDetailsFallback( root ) {
        if ( ! root ) {
            return;
        }
        var detailsList = root.querySelectorAll( '.kstls-details' );
        var supportsHas = false;
        try {
            supportsHas = CSS && CSS.supports && CSS.supports( 'selector(:has(*))' );
        } catch ( e ) {
            supportsHas = false;
        }
        if ( supportsHas ) {
            return;
        }
        for ( var i = 0; i < detailsList.length; i++ ) {
            ( function( details ) {
                var item    = details.closest( '.kstls-item' );
                var excerpt = item ? item.querySelector( '.kstls-description-excerpt' ) : null;
                if ( ! excerpt ) {
                    return;
                }
                details.addEventListener( 'toggle', function() {
                    if ( details.open ) {
                        excerpt.style.display = 'none';
                    } else {
                        excerpt.style.display = '';
                    }
                } );
            } )( detailsList[ i ] );
        }
    }

    function init() {
        var containers = document.querySelectorAll( '.kstls-tubelist' );
        for ( var i = 0; i < containers.length; i++ ) {
            var container = containers[ i ];
            if ( container.classList.contains( 'kstls-mode-paginate' ) ) {
                setupPaginate( container );
            } else if ( container.classList.contains( 'kstls-mode-loadmore' ) ) {
                setupLoadMore( container );
            } else if ( container.classList.contains( 'kstls-mode-carousel' ) ) {
                setupCarousel( container );
            }
            setupDetailsFallback( container );
        }
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', init );
    } else {
        init();
    }
} )();
