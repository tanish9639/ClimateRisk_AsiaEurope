### PART B - Next-day MAXIMUM TEMPERATURE, test = Sep-Dec 2025

**All** (n=976)

| Model | R2 | MAE (C) | RMSE (C) |
|---|---|---|---|
| Persistence | 0.943 [0.923, 0.946] | 1.778 [1.663, 1.881] | 2.453 [2.294, 2.606] |
| LinearRegression | 0.949 [0.930, 0.952] | 1.754 [1.624, 1.860] | 2.314 [2.151, 2.469] |
| RandomForest | 0.941 [0.918, 0.945] | 1.838 [1.729, 1.956] | 2.479 [2.336, 2.641] |

**Europe** (n=488)

| Model | R2 | MAE (C) | RMSE (C) |
|---|---|---|---|
| Persistence | 0.907 [0.828, 0.918] | 1.805 [1.559, 2.021] | 2.418 [2.093, 2.685] |
| LinearRegression | 0.912 [0.842, 0.921] | 1.836 [1.562, 2.067] | 2.347 [2.021, 2.624] |
| RandomForest | 0.899 [0.806, 0.910] | 1.949 [1.721, 2.169] | 2.519 [2.247, 2.787] |

**Asia** (n=488)

| Model | R2 | MAE (C) | RMSE (C) |
|---|---|---|---|
| Persistence | 0.939 [0.908, 0.945] | 1.752 [1.586, 1.932] | 2.487 [2.271, 2.704] |
| LinearRegression | 0.949 [0.922, 0.955] | 1.672 [1.474, 1.857] | 2.281 [2.049, 2.505] |
| RandomForest | 0.941 [0.910, 0.949] | 1.727 [1.559, 1.906] | 2.438 [2.198, 2.675] |

**Cross-validation (mean of May-Aug folds)**

                     R2    MAE   RMSE
model                                
LinearRegression  0.860  2.020  2.662
Persistence       0.837  2.137  2.867
RandomForest      0.845  2.141  2.810

**Paired tests on daily absolute error (p-values)**

         model_1          model_2  mean_abs_err_diff_C  p_ttest  p_wilcoxon
     Persistence LinearRegression               0.0245   0.4781      0.5508
     Persistence     RandomForest              -0.0598   0.0995      0.0773
LinearRegression     RandomForest              -0.0843   0.0107      0.0110

**Residual analysis (test period)**

           model  mean_resid  sd_resid   skew  excess_kurtosis  lag1_autocorr  durbin_watson
     Persistence      -0.184     2.446 -0.537            1.594         -0.119          2.237
LinearRegression      -0.008     2.314 -0.554            1.055          0.065          1.869
    RandomForest      -0.291     2.462 -0.488            1.191          0.039          1.923
