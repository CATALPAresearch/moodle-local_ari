const path = require('path');
const webpack = require('webpack');
const { VueLoaderPlugin } = require('vue-loader');
const TerserPlugin = require('terser-webpack-plugin');
const FileManagerPlugin = require('filemanager-webpack-plugin');

// const isDevServer = process.argv.find(v => v.includes('webpack-dev-server'));

module.exports = (env, options) => {

    exports = {
        entry: './src/main.ts',
        output: {
            path: path.resolve(__dirname, '../amd/build'),
            publicPath: '/dist/',
            filename: 'app-lazy.min.js',
            chunkFilename: "[id].app-lazy.min.js?v=[hash]",
            libraryTarget: 'amd',
        },
        module: {
            rules: [
                {
                    test: /\.css$/,
                    use: [
                        'style-loader',
                        'css-loader'
                    ],
                },
                {
                    test: /\.vue$/,
                    loader: 'vue-loader',
                },
                {
                    test: /\.tsx?$/,
                    loader: "ts-loader",
                    exclude: /node_modules/,
                    options: {
                        // Tell to ts-loader: if you check .vue file extension, handle it like a ts file
                        appendTsSuffixTo: [/\.vue$/]
                    }
                }
            ]
        },
        resolve: {
            alias: {
                '@': path.resolve(__dirname, "./src/"),
            },
            extensions: ['*', '.tsx', '.ts', '.js', '.vue', '.json']
        },
        devServer: {
            historyApiFallback: true,
            headers: {
                'Access-Control-Allow-Origin': '*'
            },
            allowedHosts: 'all',
            server: 'https',
            client: {
                overlay: true,
                webSocketURL: 'wss://127.0.0.1:8080/ws',
            },
            hot: true,
        },
        performance: {
            hints: false
        },
        devtool: 'source-map', // '#eval-source-map',
        plugins: [
            new VueLoaderPlugin(),
            // Vue 3's bundler build reads these as compile-time feature flags.
            // See: https://link.vuejs.org/feature-flags
            new webpack.DefinePlugin({
                __VUE_OPTIONS_API__: 'true',
                __VUE_PROD_DEVTOOLS__: 'false',
                __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: 'false',
            }),
            new FileManagerPlugin({
                events: {
                    onStart: {
                        delete: [
                            {
                                source: path.resolve(__dirname, '../amd/src/app-lazy.js'),
                                options: { force: true },
                            },
                            {
                                source: path.resolve(__dirname, '../amd/build/app-lazy.min.js'),
                                options: { force: true },
                            },
                        ],
                    },
                    onEnd: {
                        copy: [
                            { source: path.resolve(__dirname, '../amd/build'), destination: path.resolve(__dirname, '../amd/src') },
                        ],
                        move: [
                            { source: path.resolve(__dirname, '../amd/src/app-lazy.min.js'), destination: path.resolve(__dirname, '../amd/src/app-lazy.js') },
                        ],
                        delete: [
                            {
                                source: path.resolve(__dirname, '../amd/src/app-lazy.min.js'),
                                options: { force: true },
                            },
                        ],
                    },
                }
            }),
        ],
        watchOptions: {
            ignored: /node_modules/
        },
        externals: {
            'core/ajax': {
                amd: 'core/ajax'
            },
            'core/str': {
                amd: 'core/str'
            },
            'core/modal_factory': {
                amd: 'core/modal_factory'
            },
            'core/modal_events': {
                amd: 'core/modal_events'
            },
            'core/fragment': {
                amd: 'core/fragment'
            },
            'core/yui': {
                amd: 'core/yui'
            },
            'core/localstorage': {
                amd: 'core/localstorage'
            },
            'core/notification': {
                amd: 'core/notification'
            },
            'jquery': {
                amd: 'jquery'
            },
            'jqueryui': {
                amd: 'jqueryui'
            }
        }
    };

    if (options.mode === 'production') {
        exports.devtool = false;
        exports.optimization = {
            minimizer: [
                new TerserPlugin({
                    parallel: true,
                    terserOptions: {
                        // https://github.com/webpack-contrib/terser-webpack-plugin#terseroptions
                    }
                }),
            ]
        };
    }

    return exports;
};

