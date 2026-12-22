const { src, dest, series, parallel, watch } = require('gulp');
const sass = require('gulp-dart-sass');
const cleanCSS = require('gulp-clean-css');
const concat = require('gulp-concat');
const terser = require('gulp-terser');

// Paths
const paths = {
  styles: {
    src: ['sass/src/*.scss', '!sass/src/chat-widget.scss'],
    dest: 'css',
    output: 'site.css'
  },
  chatStyles: {
    src: 'sass/src/chat-widget.scss',
    dest: 'css'
  },
  scripts: {
    src: 'scripts/src/*.js',
    dest: 'scripts/site',
    output: 'site.js'
  },
  images: {
    src: 'images/src/*.{png,jpg,jpeg}',
    dest: 'images/site'
  }
};

// Compile SCSS
function compileSiteSass() {
  return src(paths.styles.src)
    .pipe(sass().on('error', sass.logError))
    .pipe(concat(paths.styles.output))
    .pipe(cleanCSS())
    .pipe(dest(paths.styles.dest));
}

// Deep Chat's stylesheet must stay separate from the global site CSS.
function compileChatSass() {
  return src(paths.chatStyles.src)
    .pipe(sass())
    .pipe(cleanCSS())
    .pipe(dest(paths.chatStyles.dest));
}

const compileSass = parallel(compileSiteSass, compileChatSass);

// Combine & Minify JS
function compileJS() {
  return src(paths.scripts.src)
    .pipe(concat(paths.scripts.output))
    .pipe(terser())
    .pipe(dest(paths.scripts.dest));
}

// Optimize Images
function optimizeImages() {
  return src(paths.images.src)
    .pipe(dest(paths.images.dest));
}

// Watch Task
function watchFiles() {
  watch('sass/src/**/*.scss', compileSass);
  watch(paths.scripts.src, compileJS);
  watch(paths.images.src, optimizeImages);
}

exports.sass = compileSass;
exports.js = compileJS;
exports.images = optimizeImages;
exports.watch = watchFiles;
exports.default = parallel(compileSass, compileJS, optimizeImages);
