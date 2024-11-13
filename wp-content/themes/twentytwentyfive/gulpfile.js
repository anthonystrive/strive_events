let gulp        = require('gulp'),
    jshint      = require('gulp-jshint'),
    browserSync = require('browser-sync'),
    less        = require('gulp-less'),
    path        = require('path'),
    concat      = require('gulp-concat'),
    autoprefixer = require('gulp-autoprefixer'),
    cleanCSS    = require('gulp-clean-css'),
    filesize    = require('gulp-filesize'),
    notify      = require('gulp-notify'),
    plumber     = require('gulp-plumber'),
    sourcemaps  = require('gulp-sourcemaps'),
    gutil = require('gulp-util'),
    babel = require('gulp-babel'),
    realFavicon = require('gulp-real-favicon'),
    fs = require('fs');

let filter          = require('gulp-filter'),
    uglify          = require('gulp-uglify');


let config = require('./gulp-config.json');

// Compile and minify all less files under the less folder and send them to css folder.
// main.min.css
gulp.task('less', () => {

    const lessFiles = [
        './assets/less/main.less',
    ];

    return gulp.src(lessFiles)
        .pipe(plumber())
        .pipe(sourcemaps.init())
        .pipe(concat('main.css'))
        .pipe(less({
            paths:[path.join(__dirname, 'less')]
        }).on('error', function(err){
            gutil.log(err);
            this.emit('end');
        }))
        .pipe(autoprefixer({
            browsers: ['last 2 versions'],
            cascade: false
        }))
        .pipe(cleanCSS({debug: true}, function(details) {
            console.log(details.name + ': ' + details.stats.originalSize);
            console.log(details.name + ': ' + details.stats.minifiedSize);
        }))
        .pipe(filesize())
        .pipe(sourcemaps.write('maps'))
        .pipe(gulp.dest('./dist/css'))
        .pipe(browserSync.stream())
        .pipe(notify({ message: "Style compressed", onLast: true}) );
});
gulp.task('adminless', () => {

    const lessFiles = [
        './assets/less/admin-styles.less'
    ];

    return gulp.src(lessFiles)
        .pipe(plumber())
        .pipe(sourcemaps.init())
        .pipe(concat('admin.css'))
        .pipe(less({
            paths:[path.join(__dirname, 'less')]
        }).on('error', function(err){
            gutil.log(err);
            this.emit('end');
        }))
        .pipe(autoprefixer({
            browsers: ['last 2 versions'],
            cascade: false
        }))
        .pipe(cleanCSS({debug: true}, function(details) {
            console.log(details.name + ': ' + details.stats.originalSize);
            console.log(details.name + ': ' + details.stats.minifiedSize);
        }))
        .pipe(filesize())
        .pipe(sourcemaps.write('maps'))
        .pipe(gulp.dest('./dist/css'))
        .pipe(browserSync.stream())
        .pipe(notify({ message: "Style compressed", onLast: true}) );
});


gulp.task('wysiwyg', () => {

    const lessFiles = [
        './assets/less/wysiwyg.less'
    ];

    return gulp.src(lessFiles)
        .pipe(plumber())
        .pipe(sourcemaps.init())
        .pipe(concat('wysiwyg.css'))
        .pipe(less({
            paths:[path.join(__dirname, 'less')]
        }).on('error', function(err){
            gutil.log(err);
            this.emit('end');
        }))
        .pipe(autoprefixer({
            browsers: ['last 2 versions'],
            cascade: false
        }))
        .pipe(cleanCSS({debug: true}, function(details) {
            console.log(details.name + ': ' + details.stats.originalSize);
            console.log(details.name + ': ' + details.stats.minifiedSize);
        }))
        .pipe(filesize())
        .pipe(sourcemaps.write('maps'))
        .pipe(gulp.dest('./dist/css'))
        .pipe(notify({ message: "Style compressed", onLast: true}) );

});

// Compile all js in javascript folder and send it to js folder.
// main.min.js
gulp.task('js', () => {

    const jsFiles = [
        './assets/js/general.js',
    ];

    return gulp.src(jsFiles)
        .pipe(plumber())
        .pipe(sourcemaps.init())
        .pipe(babel({
            presets: ['env']
        }))
        .pipe(concat('main.js'))
        .pipe(jshint.reporter('jshint-stylish'))
        .pipe(uglify())
        .pipe(filesize())
        .pipe(sourcemaps.write('maps'))
        .pipe(gulp.dest('./dist/js'))
        .pipe(browserSync.stream())
        .pipe(notify({ message: "Javascript is uglyfied", onLast: true}) );


});


gulp.task('adminjs', () => {

    const jsFiles = [
        './assets/js/admin.js',
    ];

    return gulp.src(jsFiles)
        .pipe(plumber())
        .pipe(sourcemaps.init())
        .pipe(babel({
            presets: ['env']
        }))
        .pipe(concat('admin.js'))
        .pipe(jshint.reporter('jshint-stylish'))
        .pipe(uglify())
        .pipe(filesize())
        .pipe(sourcemaps.write('maps'))
        .pipe(gulp.dest('./dist/js'))
        .pipe(browserSync.stream())
        .pipe(notify({ message: "Javascript is uglyfied", onLast: true}) );


});
// File where the favicon markups are stored
var FAVICON_DATA_FILE = 'faviconData.json';

// Generate the icons. This task takes a few seconds to complete.
// You should run it at least once to create the icons. Then,
// you should run it whenever RealFaviconGenerator updates its
// package (see the check-for-favicon-update task below).
gulp.task('generate-favicon', function (done) {
    realFavicon.generateFavicon({
        masterPicture: './assets/img/empowered-logo.png',
        dest: './assets/img/favicon',
        iconsPath: '{{ theme.link }}/assets/img/favicon/',
        design: {
            ios: {
                pictureAspect: 'backgroundAndMargin',
                backgroundColor: '#ffffff',
                margin: '14%',
                assets: {
                    ios6AndPriorIcons: true,
                    ios7AndLaterIcons: true,
                    precomposedIcons: true,
                    declareOnlyDefaultIcon: true
                }
            },
            desktopBrowser: {
                design: 'raw'
            },
            windows: {
                pictureAspect: 'noChange',
                backgroundColor: '#2d89ef',
                onConflict: 'override',
                assets: {
                    windows80Ie10Tile: true,
                    windows10Ie11EdgeTiles: {
                        small: true,
                        medium: true,
                        big: true,
                        rectangle: true
                    }
                }
            },
            androidChrome: {
                pictureAspect: 'noChange',
                themeColor: '#ffffff',
                manifest: {
                    name: 'amerginhub',
                    display: 'standalone',
                    orientation: 'notSet',
                    onConflict: 'override',
                    declared: true
                },
                assets: {
                    legacyIcon: false,
                    lowResolutionIcons: false
                }
            },
            safariPinnedTab: {
                pictureAspect: 'blackAndWhite',
                threshold: 91.40625,
                themeColor: '#ff6a00'
            }
        },
        settings: {
            compression: 5,
            scalingAlgorithm: 'Mitchell',
            errorOnImageTooSmall: false,
            readmeFile: false,
            htmlCodeFile: false,
            usePathAsIs: false
        },
        versioning: {
            paramName: 'v',
            paramValue: 'oLJrxABY8O'
        },
        markupFile: FAVICON_DATA_FILE
    }, function () {
        done();
    });
});

// Inject the favicon markups in your HTML pages. You should run
// this task whenever you modify a page. You can keep this task
// as is or refactor your existing HTML pipeline.
gulp.task('inject-favicon-markups', function () {
    return gulp.src(['./views/base.twig'])
        .pipe(realFavicon.injectFaviconMarkups(JSON.parse(fs.readFileSync(FAVICON_DATA_FILE)).favicon.html_code))
        .pipe(gulp.dest('./views/'));
});

// Check for updates on RealFaviconGenerator (think: Apple has just
// released a new Touch icon along with the latest version of iOS).
// Run this task from time to time. Ideally, make it part of your
// continuous integration system.
gulp.task('check-for-favicon-update', function (done) {
    var currentVersion = JSON.parse(fs.readFileSync(FAVICON_DATA_FILE)).version;
    realFavicon.checkForUpdates(currentVersion, function (err) {
        if (err) {
            throw err;
        }
    });
});
// Compile all js registered in bower.json file and send to js folder too.
// vendor.min.js
gulp.task('vendor_js', () => {

    const jsFiles = [
        "./node_modules/clipboard/dist/clipboard.min.js",
        "./node_modules/@popperjs/core/dist/umd/popper.js",
        "./node_modules/swiper/swiper-bundle.min.js",
        "./node_modules/slick-carousel/slick/slick.min.js",
        "./node_modules/sticky-js/dist/sticky.min.js",
        "./node_modules/lozad/dist/lozad.js",
        "./node_modules/jquery-accessible-accordion-aria/index.js",
        "./node_modules/jquery-accessible-tabpanel-aria/jquery-accessible-tabs.js",
        "./node_modules/jquery-accessible-modal-window-aria/jquery-accessible-modal-window-aria.js",
        "./node_modules/intersection-observer/intersection-observer.js",
        "./node_modules/odometer/odometer.min.js",
        // "./node_modules/@fortawesome/fontawesome-pro/js/regular.js",
        // "./node_modules/@fortawesome/fontawesome-pro/js/solid.js",
        // "./node_modules/@fortawesome/fontawesome-pro/js/fontawesome.js",
        // "./node_modules/@fortawesome/fontawesome-pro/js/duotone.js",
        "./node_modules/bxslider/src/js/jquery.bxslider.js",
        "./node_modules/@fancyapps/fancybox/dist/jquery.fancybox.js"
    ];

    return gulp.src(jsFiles)
        .pipe(plumber())
        .pipe(sourcemaps.init())
        .pipe(filter('**/*.js', {restore: true}))
        .pipe(concat('vendor.js'))
        .pipe(uglify())
        .pipe(filesize())
        .pipe(sourcemaps.write('maps'))
        .pipe(plumber.stop())
        .pipe(gulp.dest('./dist/js'))
        .pipe(notify({message: "Vendor js is successfully compressed", onLast: true}));

});

// Compress fonts and send to fonts folder.
gulp.task('fonts', (done) => {

    const fonts = [
        './assets/fonts/**/*'
    ];

    return gulp.src(fonts)
        .pipe(gulp.dest('./dist/fonts'))
        .pipe(notify({message: "Fonts are compressed", onLast: true}));

});

gulp.task('images', (done) => {

    const images = [
        './assets/img/**/*'
    ];

    return gulp.src(images)
        .pipe(gulp.dest('./dist/img'))
        .pipe(notify({message: "images are compressed", onLast: true}));

});

// Watch all tasks and generate synced browser with the updated changes.
gulp.task('watch', (done) => {
    var cookies = {};
    browserSync.init({
        proxy: {
            target: config.proxy,
            proxyReq: [
                function (proxyReq) {
                    var cookieText = Object.keys(cookies).map(function (name) {
                        return name + '=' + cookies[name];
                    }).join('; ')
                    if (proxyReq._headers.cookie) {
                        proxyReq.setHeader('cookie', cookieText);
                    }
                }
            ],
            proxyRes: [
                function (proxyRes, req, res) {
                    if (proxyRes.headers && proxyRes.headers['set-cookie']) {
                        proxyRes.headers['set-cookie'].forEach(function (cookie) {
                            var name, value;
                            var t = cookie.split(';')[0].split('=');
                            name = t[0];
                            value = t[1];
                            cookies[name] = value;
                        });
                    }
                }
            ]
        },
        port: config.port,
        browser: config.browser,
        open: 'local',
        logPrefix: config.logPrefix,
        snippetOptions: {
            whitelist: [],
            blacklist: []
        }
    });
    //gulp.watch('./assets/less/**/*.less', gulp.parallel( 'less', 'wysiwyg', 'adminless' ));
    gulp.watch('./assets/less/**/*.less', gulp.parallel( 'less' ));
    gulp.watch(['./assets/js/**/*.js','./views/**/*'], gulp.parallel( 'js', 'adminjs' ));
    gulp.watch(['*/*/*.php', '*/*/*.twig']).on('change', browserSync.reload);
    gulp.watch(['./assets/fonts/**/*'], gulp.parallel('fonts'));

    done();
});

// Type gulp 'dev or vendor' or just gulp in the terminal to run the tasks
//gulp.task('dev', gulp.parallel( 'js', 'less', 'wysiwyg', 'watch', 'adminless', 'adminjs' ));
gulp.task('dev', gulp.parallel( 'js', 'less', 'watch' ));
gulp.task('vendor', gulp.parallel( 'vendor_js' ));
gulp.task('default', gulp.parallel( 'vendor_js', 'js', 'less', 'wysiwyg', 'fonts', 'images' ));
gulp.task('favicon', gulp.series( 'generate-favicon', 'inject-favicon-markups' ));



